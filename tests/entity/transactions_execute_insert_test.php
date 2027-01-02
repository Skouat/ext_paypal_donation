<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\tests\entity;

use skouat\ppde\exception\transaction_exception;

/**
 * The duplicate txn_id path is covered against a real DBMS in transactions_insert_test; a non-duplicate INSERT
 * failure cannot be triggered portably across DBMS, hence the mocked driver here.
 */
class transactions_execute_insert_test extends \phpbb_test_case
{
	/**
	 * @param \phpbb\db\driver\driver_interface $db
	 *
	 * @return \skouat\ppde\entity\transactions
	 * @access private
	 */
	private function make_entity($db)
	{
		$language = $this->createMock(\phpbb\language\language::class);
		$entity = new \skouat\ppde\entity\transactions($db, $language, 'phpbb_ppde_txn_log');
		$entity->set_txn_id('TXN_TEST');

		return $entity;
	}

	/**
	 * @param \skouat\ppde\entity\transactions $entity
	 * @param string                           $sql
	 *
	 * @return void
	 * @access private
	 */
	private function invoke($entity, string $sql): void
	{
		$m = new \ReflectionMethod($entity, 'execute_insert');
		$m->setAccessible(true);
		$m->invoke($entity, $sql);
	}

	public function test_success_is_silent_and_restores_error_mode()
	{
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		// A successful INSERT must not run the duplicate lookup.
		$db->expects($this->once())->method('sql_query')->willReturn(true);
		$db->expects($this->exactly(2))->method('sql_return_on_error');

		$this->invoke($this->make_entity($db), 'INSERT x');
		$this->addToAssertionCount(1);
	}

	public function test_non_duplicate_failure_throws_runtime_with_sql_error_message()
	{
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		// INSERT fails, then the duplicate lookup finds no row.
		$db->method('sql_query')->willReturn(false);
		$db->method('sql_fetchfield')->willReturn(false);
		$db->method('get_sql_error_returned')->willReturn([
			'message' => 'Column txn_errors cannot be null',
			'code'    => 1048,
		]);

		try
		{
			$this->invoke($this->make_entity($db), 'INSERT x');
			$this->fail('Expected RuntimeException was not thrown');
		}
		catch (transaction_exception $e)
		{
			// A transaction_exception would make the webhook skip retries; PayPal must retry instead.
			$this->fail('Non-duplicate failure must not raise transaction_exception');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('Column txn_errors cannot be null', $e->getMessage());
		}
	}

	public function test_non_duplicate_failure_without_error_message_throws_runtime()
	{
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')->willReturn(false);
		$db->method('sql_fetchfield')->willReturn(false);
		$db->method('get_sql_error_returned')->willReturn([]);

		// expectExceptionMessage('') is a substring match that always passes, so the empty message is asserted explicitly.
		$thrown = null;
		try
		{
			$this->invoke($this->make_entity($db), 'INSERT x');
		}
		catch (\RuntimeException $e)
		{
			$thrown = $e;
		}

		$this->assertInstanceOf(\RuntimeException::class, $thrown);
		$this->assertNotInstanceOf(transaction_exception::class, $thrown);
		$this->assertSame('', $thrown->getMessage());
	}

	public function test_duplicate_failure_throws_transaction_exception()
	{
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')->willReturn(false);
		$db->method('sql_fetchfield')->willReturn(1);
		$db->method('get_sql_error_returned')->willReturn([
			'message' => 'Duplicate entry',
			'code'    => 1062,
		]);

		$this->expectException(transaction_exception::class);

		$this->invoke($this->make_entity($db), 'INSERT x');
	}
}
