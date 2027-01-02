<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\migrations\v40x;

/**
 * Normalizes REST transaction strings like operators\transactions::build_data_ary().
 *
 * IPN rows are already escaped. No revert_data(): the raw form is lost.
 */
class v400_m9_normalize_rest_transactions extends \phpbb\db\migration\migration
{
	use \skouat\ppde\entity\transaction_data_builder;

	private const BATCH_SIZE = 500;
	private const REST_TXN_TYPES = ['ppde_rest_donation', 'ppde_rest_refund'];

	public static function depends_on()
	{
		return ['\skouat\ppde\migrations\v40x\v400_m8_remove_intl_detection_config'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'normalize_rest_transactions']]],
		];
	}

	/**
	 * Normalize one batch of REST transactions; only changed rows are written.
	 *
	 * @param int|false $last_id Last processed transaction_id (migrator state)
	 *
	 * @return int|null Next state, null when done
	 * @access public
	 */
	public function normalize_rest_transactions($last_id = 0)
	{
		$table = $this->table_prefix . 'ppde_txn_log';
		$string_columns = [];

		foreach ($this->transaction_data_template() as $field => [, $type, $length])
		{
			if ($type === 'string')
			{
				$string_columns[$field] = $length;
			}
		}

		$sql = 'SELECT transaction_id, ' . implode(', ', array_keys($string_columns)) . '
			FROM ' . $table . '
			WHERE transaction_id > ' . (int) $last_id . '
				AND ' . $this->db->sql_in_set('txn_type', self::REST_TXN_TYPES) . '
			ORDER BY transaction_id ASC';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);

		$rows = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);

		foreach ($rows as $row)
		{
			$changes = [];

			foreach ($string_columns as $field => $length)
			{
				$normalized = $this->normalize_stored_string((string) $row[$field], $length);

				if ($normalized !== (string) $row[$field])
				{
					$changes[$field] = $normalized;
				}
			}

			if (!empty($changes))
			{
				$this->db->sql_query('UPDATE ' . $table . '
					SET ' . $this->db->sql_build_array('UPDATE', $changes) . '
					WHERE transaction_id = ' . (int) $row['transaction_id']);
			}

			$last_id = (int) $row['transaction_id'];
		}

		if (count($rows) < self::BATCH_SIZE)
		{
			return null;
		}

		return $last_id;
	}
}
