<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\tests\migrations;

/**
 * @group database
 */
class normalize_rest_transactions_test extends \phpbb_database_test_case
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;
	/** @var \skouat\ppde\migrations\v40x\v400_m9_normalize_rest_transactions */
	protected $migration;
	protected $table_prefix;

	static protected function setup_extensions()
	{
		return ['skouat/ppde'];
	}

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/normalize_rest_transactions.xml');
	}

	protected function setUp(): void
	{
		global $phpbb_root_path, $phpEx, $table_prefix;

		parent::setUp();

		$this->table_prefix = $table_prefix;
		$this->db = $this->new_dbal();

		$this->migration = new \skouat\ppde\migrations\v40x\v400_m9_normalize_rest_transactions(
			new \phpbb\config\config([]),
			$this->db,
			new \phpbb\db\tools\tools($this->db),
			$phpbb_root_path,
			$phpEx,
			$table_prefix
		);
	}

	/**
	 * Replays the migrator loop on the custom step.
	 *
	 * @return void
	 * @access private
	 */
	private function run_migration(): void
	{
		$state = false;

		do
		{
			$state = $this->migration->normalize_rest_transactions($state);
		}
		while ($state !== null);
	}

	/**
	 * @param int $transaction_id
	 *
	 * @return array
	 * @access private
	 */
	private function fetch_row(int $transaction_id): array
	{
		$sql = 'SELECT payer_email, first_name
			FROM ' . $this->table_prefix . 'ppde_txn_log
			WHERE transaction_id = ' . (int) $transaction_id;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row;
	}

	public function test_raw_rest_row_is_escaped()
	{
		$this->run_migration();

		$row = $this->fetch_row(1);
		$this->assertSame('a&amp;b&quot;c@example.com', $row['payer_email']);
		$this->assertSame('&lt;b&gt;x&lt;/b&gt;', $row['first_name']);
	}

	public function test_escaped_rest_row_is_not_escaped_twice()
	{
		$this->run_migration();

		$this->assertSame('a&amp;b@example.com', $this->fetch_row(2)['payer_email']);
	}

	public function test_ipn_row_is_left_untouched()
	{
		$this->run_migration();

		$row = $this->fetch_row(3);
		$this->assertSame('x&y@example.com', $row['payer_email']);
		$this->assertSame('<i>', $row['first_name']);
	}

	public function test_migration_can_be_replayed()
	{
		$this->run_migration();
		$first = [$this->fetch_row(1), $this->fetch_row(2), $this->fetch_row(3)];

		$this->run_migration();

		$this->assertSame($first, [$this->fetch_row(1), $this->fetch_row(2), $this->fetch_row(3)]);
	}
}
