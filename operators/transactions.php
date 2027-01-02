<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2020 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\operators;

use phpbb\db\driver\driver_interface;
use skouat\ppde\entity\transaction_data_builder;
use skouat\ppde\ppde_constants;

class transactions
{
	use transaction_data_builder;
	protected $db;
	protected $ppde_transactions_log_table;

	/**
	 * Constructor
	 *
	 * @param driver_interface $db                          Database connection
	 * @param string           $ppde_transactions_log_table Table name
	 *
	 * @access public
	 */
	public function __construct(driver_interface $db, $ppde_transactions_log_table)
	{
		$this->db = $db;
		$this->ppde_transactions_log_table = $ppde_transactions_log_table;
	}

	/**
	 * SQL Query to return Transaction log data table
	 *
	 * @param $transaction_id
	 *
	 * @return string
	 * @access public
	 */
	public function build_sql_data($transaction_id = 0): string
	{
		$sql_ary = [
			'SELECT'    => 'txn.*, u.username, u.user_colour',
			'FROM'      => [$this->ppde_transactions_log_table => 'txn'],
			'LEFT_JOIN' => [
				[
					'FROM' => [USERS_TABLE => 'u'],
					'ON'   => 'u.user_id = txn.user_id',
				],
			],
			'ORDER_BY'  => 'txn.transaction_id',
		];

		if ((int) $transaction_id)
		{
			$sql_ary['WHERE'] = 'txn.transaction_id = ' . (int) $transaction_id;
		}

		return $this->db->sql_build_query('SELECT', $sql_ary);
	}

	/**
	 * SQL Query to count how many donated
	 *
	 * @param bool   $detailed
	 * @param string $order_by
	 *
	 * @return array
	 * @access public
	 */
	public function sql_donorlist_ary($detailed = false, $order_by = ''): array
	{
		// Build sql request
		$sql_donorslist_ary = [
			'SELECT'   => 'txn.user_id, txn.mc_currency',
			'FROM'     => [$this->ppde_transactions_log_table => 'txn'],
			'WHERE'    => $this->donorlist_where(),
			'GROUP_BY' => 'txn.user_id, txn.mc_currency',
		];

		if ($order_by)
		{
			$sql_donorslist_ary['ORDER_BY'] = $order_by;
		}

		if ($detailed)
		{
			$sql_donorslist_ary['SELECT'] = 'txn.user_id, txn.mc_currency, SUM(txn.mc_gross) AS amount';
			$sql_donorslist_ary['LEFT_JOIN'] = [
				[
					'FROM' => [USERS_TABLE => 'u'],
					'ON'   => 'u.user_id = txn.user_id',
				]];
		}

		return $sql_donorslist_ary;
	}

	/**
	 * Count distinct donors, regardless of currency.
	 *
	 * @return array
	 * @access public
	 */
	public function sql_donors_count_ary(): array
	{
		return [
			'SELECT'   => 'txn.user_id',
			'FROM'     => [$this->ppde_transactions_log_table => 'txn'],
			'WHERE'    => $this->donorlist_where(),
			'GROUP_BY' => 'txn.user_id',
		];
	}

	/**
	 * Shared WHERE for the donors list: registered donors, completed live donations.
	 *
	 * @return string
	 * @access private
	 */
	private function donorlist_where(): string
	{
		return 'txn.user_id <> ' . ANONYMOUS . "
			AND txn.payment_status = '" . ppde_constants::STATUS_COMPLETED . "'
			AND txn.test_ipn = 0";
	}

	/**
	 * SQL Query to return information of the last donation of the donor
	 *
	 * @param int $transaction_id
	 *
	 * @return array
	 * @access public
	 */
	public function sql_last_donation_ary($transaction_id): array
	{
		// Build sql request
		return [
			'SELECT' => 'txn.payment_date, txn.mc_gross, txn.mc_currency',
			'FROM'   => [$this->ppde_transactions_log_table => 'txn'],
			'WHERE'  => 'txn.transaction_id = ' . (int) $transaction_id,
		];
	}

	/**
	 * Build SQL Query to return the donors list
	 *
	 * @param array $sql_donorlist_ary
	 *
	 * @return string
	 * @access public
	 */
	public function build_sql_donorlist_data($sql_donorlist_ary): string
	{
		// Return all transactions entities
		return $this->db->sql_build_query('SELECT', $sql_donorlist_ary);
	}

	/**
	 * Returns total entries of selected field
	 *
	 * @param array  $count_sql_ary
	 * @param string $selected_field
	 *
	 * @return int
	 * @access public
	 */
	public function query_sql_count($count_sql_ary, $selected_field): int
	{
		if (array_key_exists('GROUP_BY', $count_sql_ary))
		{
			$count_sql_ary['SELECT'] = $count_sql_ary['GROUP_BY'];
			unset($count_sql_ary['ORDER_BY']);

			$inner_sql = $this->db->sql_build_query('SELECT', $count_sql_ary);

			$sql = 'SELECT COUNT(*) AS total_entries FROM (' . $inner_sql . ') ppde_donors';
		}
		else
		{
			$count_sql_ary['SELECT'] = 'COUNT(' . $selected_field . ') AS total_entries';
			unset($count_sql_ary['ORDER_BY'], $count_sql_ary['GROUP_BY']);

			$sql = $this->db->sql_build_query('SELECT', $count_sql_ary);
		}

		$result = $this->db->sql_query($sql);
		$field = (int) $this->db->sql_fetchfield('total_entries');
		$this->db->sql_freeresult($result);

		return $field;
	}

	/**
	 * Returns the SQL Query for displaying simple transactions details
	 *
	 * @param string $keywords
	 * @param string $sort_by
	 * @param int    $log_time
	 *
	 * @return array
	 * @access public
	 */
	public function get_logs_sql_ary($keywords, $sort_by, $log_time): array
	{
		$sql_keywords = '';
		if (!empty($keywords))
		{
			$sql_keywords = $this->generate_sql_keyword($keywords);
		}

		$get_logs_sql_ary = [
			'SELECT'   => 'txn.transaction_id, txn.txn_id, txn.test_ipn, txn.confirmed, txn.txn_errors, txn.payment_date, txn.payment_status, txn.user_id, u.username, u.user_colour',
			'FROM'     => [
				$this->ppde_transactions_log_table => 'txn',
				USERS_TABLE                        => 'u',
			],
			'WHERE'    => 'txn.user_id = u.user_id ' . $sql_keywords,
			'ORDER_BY' => $sort_by,
		];

		if ($log_time)
		{
			$get_logs_sql_ary['WHERE'] = 'txn.payment_date >= ' . (int) $log_time . '
					AND ' . $get_logs_sql_ary['WHERE'];
		}

		return $get_logs_sql_ary;
	}

	/**
	 * Generates a SQL condition for the specified keywords.
	 *
	 * @param string $keywords           The keywords the user specified to search for
	 * @param string $statement_operator The operator used to prefix the statement ('AND' by default)
	 *
	 * @return string Returns the SQL condition searching for the keywords
	 * @access private
	 */
	private function generate_sql_keyword($keywords, $statement_operator = 'AND'): string
	{
		// No preg_quote() on $keywords: it would only add stray backslashes.
		$keywords = preg_split('#[\s|]+#u', utf8_strtolower($keywords), 0, PREG_SPLIT_NO_EMPTY);
		$sql_keywords = '';

		if (!empty($keywords))
		{
			foreach ($keywords as $index => $value)
			{
				$keywords[$index] = $this->db->sql_like_expression($this->db->get_any_char() . $value . $this->db->get_any_char());
			}

			$sql_keywords = ' ' . $statement_operator . ' (';
			$columns = ['txn.txn_id', 'u.username'];
			$sql_lowers = array();

			foreach ($columns as $column_name)
			{
				$sql_lower = $this->db->sql_lower_text($column_name);
				$sql_lowers[] = $sql_lower . ' ' . implode(' OR ' . $sql_lower . ' ', $keywords);
			}
			unset($columns);

			$sql_keywords .= implode(' OR ', $sql_lowers) . ')';
		}

		return $sql_keywords;
	}

	/**
	 * Returns user information based on the donor ID or email
	 *
	 * @param string     $type
	 * @param int|string $arg
	 *
	 * @return array|bool
	 * @access public
	 */
	public function query_donor_user_data($type = 'user', $arg = 1)
	{

		switch ($type)
		{
			case 'user':
				$sql_where = ' WHERE user_id = ' . (int) $arg;
			break;
			case 'username':
				$sql_where = " WHERE username_clean = '" . $this->db->sql_escape(utf8_clean_string($arg)) . "'";
			break;
			case 'email':
				$sql_where = " WHERE user_email = '" . $this->db->sql_escape(strtolower($arg)) . "'";
			break;
			default:
				$sql_where = '';
		}

		$sql = 'SELECT user_id, username, user_ppde_donated_amount
			FROM ' . USERS_TABLE .
			$sql_where;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row;
	}

	/**
	 * Returns simple details of all PayPal transactions logged in the database
	 *
	 * @param array $get_logs_sql_ary
	 * @param array $url_ary
	 * @param int   $limit
	 * @param int   $last_page_offset
	 *
	 * @return array $log
	 * @access public
	 */
	public function build_log_ary($get_logs_sql_ary, $url_ary, $limit = 0, $last_page_offset = 0): array
	{
		$sql = $this->db->sql_build_query('SELECT', $get_logs_sql_ary);
		$result = $this->db->sql_query_limit($sql, $limit, $last_page_offset);

		$log = [];

		while ($row = $this->db->sql_fetchrow($result))
		{
			$log[] = [
				'confirmed'      => $row['confirmed'],
				'payment_date'   => $row['payment_date'],
				'payment_status' => $row['payment_status'],
				'test_ipn'       => $row['test_ipn'],
				'transaction_id' => $row['transaction_id'],
				'txn_errors'     => $row['txn_errors'],
				'txn_id'         => $this->build_transaction_url($row['transaction_id'], $row['txn_id'], $url_ary['txn_url'], $row['confirmed']),
				'username_full'  => get_username_string('full', $row['user_id'], $row['username'], $row['user_colour'], false, $url_ary['profile_url']),
			];
		}

		$this->db->sql_freeresult($result);

		return $log;
	}

	/**
	 * Build transaction url for placing into templates.
	 *
	 * @param int    $id         The users transaction id
	 * @param string $txn_id     The txn number id
	 * @param string $custom_url optional parameter to specify a profile url. The transaction id get appended to this
	 *                           url as &amp;id={id}
	 * @param bool   $colour     If false the colour #FF0000 will be applied on the URL.
	 *
	 * @return string A string consisting of what is wanted.
	 * @access private
	 */
	private function build_transaction_url($id, $txn_id, $custom_url = '', $colour = false): string
	{
		static $_profile_cache;

		if (empty($_profile_cache))
		{
			$_profile_cache['tpl_nourl'] = '{{ TRANSACTION }}';
			$_profile_cache['tpl_url'] = '<a href="{{ TXN_URL }}">{{ TRANSACTION }}</a>';
			$_profile_cache['tpl_url_colour'] = '<a href="{{ TXN_URL }}" style="{{ TXN_COLOUR }}">{{ TRANSACTION }}</a>';
		}

		$txn_url = '';
		if ($txn_id)
		{
			$txn_url = ($custom_url !== '') ? $custom_url . '&amp;action=view&amp;id=' . $id : $txn_id;
		}

		if (!$txn_url)
		{
			return str_replace('{{ TRANSACTION }}', $txn_id, $_profile_cache['tpl_nourl']);
		}

		return str_replace(['{{ TXN_URL }}', '{{ TXN_COLOUR }}', '{{ TRANSACTION }}'], [$txn_url, 'color: #ff0000;', $txn_id], (!$colour) ? $_profile_cache['tpl_url_colour'] : $_profile_cache['tpl_url']);
	}

	/**
	 * Returns SQL WHERE clause for all marked items
	 *
	 * @param $marked
	 *
	 * @return string
	 * @access public
	 */
	public function build_marked_where_sql($marked): string
	{
		$sql_in = [];
		foreach ($marked as $mark)
		{
			$sql_in[] = $mark;
		}

		return ' WHERE ' . $this->db->sql_in_set('transaction_id', $sql_in);
	}

	/**
	 * Returns the count result for updating stats
	 *
	 * @param string $type
	 * @param bool   $test_ipn
	 *
	 * @return int
	 * @access public
	 */
	public function sql_query_count_result($type, $test_ipn): int
	{
		switch ($type)
		{
			case 'ppde_transactions_count':
			case 'ppde_transactions_count_ipn':
				$sql_ary = $this->sql_select_stats_main('txn_id');
				$sql_ary['WHERE'] = "confirmed = 1 AND payment_status = '" . ppde_constants::STATUS_COMPLETED . "' AND txn.test_ipn = " . (int) $test_ipn;
			break;
			case 'ppde_known_donors_count':
			case 'ppde_known_donors_count_ipn':
				$sql_ary = $this->sql_select_stats_main('payer_id');
				$sql_ary['LEFT_JOIN'] = [
					[
						'FROM' => [USERS_TABLE => 'u'],
						'ON'   => 'txn.user_id = u.user_id',
					],
				];
				$sql_ary['WHERE'] = '(u.user_type = ' . USER_NORMAL . ' OR u.user_type = ' . USER_FOUNDER . ') AND txn.test_ipn = ' . (int) $test_ipn;
			break;
			case 'ppde_anonymous_donors_count':
			case 'ppde_anonymous_donors_count_ipn':
				$sql_ary = $this->sql_select_stats_main('payer_id');
				$sql_ary['WHERE'] = 'txn.user_id = ' . ANONYMOUS . ' AND txn.test_ipn = ' . (int) $test_ipn;
			break;
			default:
				$sql_ary = $this->sql_select_stats_main('txn_id');
		}

		$result = $this->db->sql_query($this->db->sql_build_query('SELECT', $sql_ary));
		$count = (int) $this->db->sql_fetchfield('count_result');
		$this->db->sql_freeresult($result);

		return $count;
	}

	/**
	 * Make body of SQL query for stats calculation.
	 *
	 * @param string $field_name Name of the field
	 *
	 * @return array
	 * @access private
	 */
	private function sql_select_stats_main($field_name): array
	{
		return [
			'SELECT' => 'COUNT(DISTINCT txn.' . $field_name . ') AS count_result',
			'FROM'   => [$this->ppde_transactions_log_table => 'txn'],
		];
	}

	/**
	 * Updates the user donated amount
	 *
	 * @param int    $user_id
	 * @param string $value
	 *
	 * @return void
	 * @access public
	 */
	public function sql_update_user_stats($user_id, $value): void
	{
		$sql = 'UPDATE ' . USERS_TABLE . '
			SET user_ppde_donated_amount = ' . (float) $value . '
			WHERE user_id = ' . (int) $user_id;
		$this->db->sql_query($sql);
	}

	/**
	 * Prepare data array before sending it to $entity.
	 *
	 * Strings are normalized here, the single path to storage.
	 *
	 * @param array $data Transaction fields, raw or already escaped
	 *
	 * @return array
	 * @access public
	 */
	public function build_data_ary($data): array
	{
		$result = [];

		foreach ($this->transaction_data_template() as $field => [$default, $type, $length])
		{
			$value = array_key_exists($field, $data) ? $data[$field] : $default;
			settype($value, $type);

			if ($type === 'string')
			{
				$value = $this->normalize_stored_string($value, $length);
			}

			$result[$field] = $value;
		}

		return $result;
	}

	/**
	 * Returns the "custom" value of a transaction by its PayPal txn_id.
	 * Avoids loading the whole row into the shared transaction entity.
	 *
	 * @param string $txn_id
	 *
	 * @return string The custom value, or an empty string if not found.
	 * @access public
	 */
	public function get_custom_by_txn_id(string $txn_id): string
	{
		$sql = 'SELECT custom
		FROM ' . $this->ppde_transactions_log_table . "
		WHERE txn_id = '" . $this->db->sql_escape($txn_id) . "'";
		$result = $this->db->sql_query($sql);
		$custom = (string) $this->db->sql_fetchfield('custom');
		$this->db->sql_freeresult($result);

		return $custom;
	}

	/**
	 * Returns the payment_status of a transaction by its PayPal txn_id.
	 * Avoids loading the row into the shared entity.
	 *
	 * @param string $txn_id
	 *
	 * @return string The payment status, or an empty string if not found.
	 * @access public
	 */
	public function get_payment_status_by_txn_id($txn_id): string
	{
		$sql = 'SELECT payment_status
		FROM ' . $this->ppde_transactions_log_table . "
		WHERE txn_id = '" . $this->db->sql_escape($txn_id) . "'";
		$result = $this->db->sql_query($sql);
		$status = (string) $this->db->sql_fetchfield('payment_status');
		$this->db->sql_freeresult($result);

		return $status;
	}

	/**
	 * Whether a transaction is already fully processed (Completed).
	 *
	 * Centralises the "Completed" idempotency rule shared by the webhook
	 * listener and the capture endpoint.
	 *
	 * @param string $txn_id
	 *
	 * @return bool
	 * @access public
	 */
	public function is_txn_completed(string $txn_id): bool
	{
		return $this->get_payment_status_by_txn_id($txn_id) === ppde_constants::STATUS_COMPLETED;
	}

	/**
	 * Most recent completed donation per (user, currency) for the given donors.
	 *
	 * @param int[] $user_ids The donor user ids on the current page
	 *
	 * @return array
	 * @access public
	 */
	public function sql_last_donations_ary(array $user_ids): array
	{
		$user_ids  = array_map('intval', $user_ids);
		$completed = "'" . $this->db->sql_escape(ppde_constants::STATUS_COMPLETED) . "'";

		return [
			'SELECT'    => 'dl.transaction_id, dl.user_id, dl.mc_currency, dl.payment_date, dl.mc_gross',
			'FROM'      => [$this->ppde_transactions_log_table => 'dl'],
			'LEFT_JOIN' => [
				[
					'FROM' => [$this->ppde_transactions_log_table => 'dn'],
					'ON'   => 'dl.user_id = dn.user_id
					AND dl.mc_currency = dn.mc_currency
					AND dn.payment_status = ' . $completed . '
					AND dn.test_ipn = 0
					AND (dn.payment_date > dl.payment_date
						OR (dn.payment_date = dl.payment_date AND dn.transaction_id > dl.transaction_id))',
				],
			],
			'WHERE'     => 'dn.transaction_id IS NULL
			AND dl.payment_status = ' . $completed . '
			AND dl.test_ipn = 0
			AND dl.user_id <> ' . ANONYMOUS . '
			AND ' . $this->db->sql_in_set('dl.user_id', $user_ids ?: [0]),
		];
	}

	/**
	 * Fetch the payer/payee already stored for a transaction, so a
	 * PENDING→COMPLETED upgrade can reuse them without another PayPal API call.
	 *
	 * @param string $txn_id
	 *
	 * @return array Empty array if the transaction is not found.
	 * @access public
	 */
	public function get_parties_by_txn_id(string $txn_id): array
	{
		$sql = 'SELECT first_name, last_name, payer_email, payer_id, residence_country, receiver_email, receiver_id
		FROM ' . $this->ppde_transactions_log_table . "
		WHERE txn_id = '" . $this->db->sql_escape($txn_id) . "'";
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row ?: [];
	}
}
