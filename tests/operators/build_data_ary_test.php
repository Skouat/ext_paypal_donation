<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\tests\operators;

class build_data_ary_test extends \phpbb_test_case
{
	/** @var \skouat\ppde\operators\transactions */
	protected $operator;

	protected function setUp(): void
	{
		parent::setUp();

		if (!defined('ANONYMOUS'))
		{
			define('ANONYMOUS', 1);
		}

		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);

		$this->operator = new \skouat\ppde\operators\transactions($db, 'phpbb_ppde_txn_log');
	}

	/**
	 * @param array $overrides
	 *
	 * @return array
	 * @access private
	 */
	private function build_data(array $overrides): array
	{
		$builder = new class {
			use \skouat\ppde\entity\transaction_data_builder;

			public function build(array $overrides): array
			{
				return $this->build_transaction_data($overrides);
			}
		};

		return $this->operator->build_data_ary($builder->build($overrides));
	}

	/**
	 * Regression guard: no field must ever be cast from an array to "Array".
	 */
	public function test_build_data_ary_has_no_array_artifacts()
	{
		$data = $this->build_data(['txn_id' => 'TXN1']);

		foreach ($data as $field => $value)
		{
			$this->assertNotSame('Array', $value, "Field '$field' was cast from an array.");
			$this->assertIsNotArray($value, "Field '$field' should be scalar.");
		}

		$this->assertSame('', $data['memo']);
		$this->assertSame('', $data['payer_status']);
		$this->assertSame(0.0, $data['mc_gross']);
		$this->assertSame('TXN1', $data['txn_id']);
	}

	public function normalize_string_data()
	{
		return [
			'raw REST value is escaped'           => ['payer_email', 'a&b"c@example.com', 'a&amp;b&quot;c@example.com'],
			'escaped manual value is unchanged'   => ['payer_email', 'a&amp;b&quot;c@example.com', 'a&amp;b&quot;c@example.com'],
			'single quote kept under ENT_COMPAT'  => ['last_name', "O'Brien", "O'Brien"],
			'markup is neutralized'               => ['first_name', '<b>x</b>', '&lt;b&gt;x&lt;/b&gt;'],
			'decomposed form is composed to NFC'  => ['first_name', "Rene\u{301}", "Ren\u{e9}"],
			'plain value cut to column length'    => ['payer_id', 'ABCDEFGHIJKLMNOP', 'ABCDEFGHIJKLM'],
			'entity never split by truncation'    => ['residence_country', 'F&', 'F'],
		];
	}

	/**
	 * @dataProvider normalize_string_data
	 */
	public function test_build_data_ary_normalizes_strings($field, $input, $expected)
	{
		$data = $this->build_data([$field => $input]);

		$this->assertSame($expected, $data[$field]);
	}

	// resolve_parties() re-injects stored values.
	public function test_build_data_ary_is_idempotent()
	{
		$first = $this->build_data([
			'payer_email' => 'a&b@example.com',
			'memo'        => 'Tom & "Jerry" <3',
			'txn_id'      => 'TXN&1',
		]);

		$this->assertSame($first, $this->operator->build_data_ary($first));
	}

	public function test_build_data_ary_bounds_txn_errors()
	{
		$max_length = \skouat\ppde\entity\transactions::TXN_ERRORS_MAX_LENGTH;
		$data = $this->build_data(['txn_errors' => str_repeat('a', $max_length + 1)]);

		$this->assertSame($max_length, utf8_strlen($data['txn_errors']));
	}

	public function test_build_data_ary_leaves_non_string_fields_untouched()
	{
		$data = $this->build_data([
			'mc_gross'     => '12.50',
			'payment_date' => '1700000000',
			'test_ipn'     => 1,
		]);

		$this->assertSame(12.5, $data['mc_gross']);
		$this->assertSame(1700000000, $data['payment_date']);
		$this->assertTrue($data['test_ipn']);
	}
}
