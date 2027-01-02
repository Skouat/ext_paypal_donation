<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\entity;

trait transaction_data_builder
{
	/**
	 * Assemble a complete PPDE transaction data array from a set of overrides,
	 * filling every column with a safe default so no key is ever missing when
	 * the array reaches the operator's build_data_ary().
	 *
	 * @param array $overrides Only the fields the caller actually knows about.
	 *
	 * @return array
	 * @access protected
	 */
	protected function build_transaction_data(array $overrides): array
	{
		$defaults = array_map(static function ($pair) {
			return $pair[0];
		}, $this->transaction_data_template());

		return array_merge($defaults, $overrides);
	}

	/**
	 * Maps every persisted transaction field to its [default, type, max length] triple.
	 *
	 * Single source of truth shared by build_transaction_data() (defaults) and
	 * the operator's build_data_ary() (whitelist + casting + length bound).
	 * Every entry needs the third element: PHP 7.2 notices on short destructuring.
	 *
	 * @return array<string, array{0: mixed, 1: string, 2: int|null}>
	 * @access protected
	 */
	protected function transaction_data_template(): array
	{
		return [
			'business'          => ['', 'string', 127],
			'confirmed'         => [false, 'boolean', null],
			'custom'            => ['', 'string', 255],
			'exchange_rate'     => ['', 'string', 32],
			'first_name'        => ['', 'string', 64],
			'item_name'         => ['', 'string', 127],
			'item_number'       => ['', 'string', 127],
			'last_name'         => ['', 'string', 64],
			'mc_currency'       => ['', 'string', 8],
			'mc_gross'          => [0.0, 'float', null],
			'mc_fee'            => [0.0, 'float', null],
			'net_amount'        => [0.0, 'float', null],
			'parent_txn_id'     => ['', 'string', 19],
			'payer_email'       => ['', 'string', 127],
			'payer_id'          => ['', 'string', 13],
			'payer_status'      => ['', 'string', 16],
			'payment_date'      => [0, 'integer', null],
			'payment_status'    => ['', 'string', 18],
			'payment_type'      => ['', 'string', 10],
			'memo'              => ['', 'string', 255],
			'receiver_id'       => ['', 'string', 13],
			'receiver_email'    => ['', 'string', 127],
			'residence_country' => ['', 'string', 2],
			'settle_amount'     => [0.0, 'float', null],
			'settle_currency'   => ['', 'string', 8],
			'test_ipn'          => [false, 'boolean', null],
			'txn_errors'        => ['', 'string', \skouat\ppde\entity\transactions::TXN_ERRORS_MAX_LENGTH],
			'txn_id'            => ['', 'string', 32],
			'txn_type'          => ['', 'string', 32],
			'user_id'           => [ANONYMOUS, 'integer', null],
		];
	}

	/**
	 * Bring a string to the escaped form produced by request::variable().
	 *
	 * Decoding first keeps it idempotent; truncating after escaping bounds the stored length.
	 *
	 * @param string   $value      Raw or already escaped value
	 * @param int|null $max_length Column length, null to skip truncation
	 *
	 * @return string
	 * @access protected
	 */
	protected function normalize_stored_string(string $value, ?int $max_length): string
	{
		$value = utf8_htmlspecialchars(htmlspecialchars_decode($value, ENT_COMPAT));
		$value = utf8_normalize_nfc($value);

		if ($max_length !== null)
		{
			$value = truncate_string($value, $max_length, $max_length);
		}

		return $value;
	}
}
