<?php
/**
 *
 * PayPal Donation extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2015-2026 Skouat
 * @license GNU General Public License, version 2 (GPL-2.0)
 *
 */

namespace skouat\ppde\api\paypal;

use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;

/**
 * Verifies the authenticity of an incoming PayPal webhook notification.
 *
 * The PayPal-PHP-Server-SDK (2.3.0) does NOT provide webhook signature
 * verification, so it is implemented here using offline cryptographic
 * verification (RSA-SHA256), which is faster and has no extra API dependency.
 */
class webhook_verify
{
	use curl_transport;

	/**
	 * The PAYPAL-AUTH-ALGO header is always "SHA256withRSA".
	 */
	private const PAYPAL_AUTH_ALGO = 'SHA256withRSA';
	/**
	 * Only PayPal's certificate endpoint may be fetched, to prevent arbitrary outbound requests.
	 */
	private const CERT_PATH_PREFIX = '/v1/notifications/certs/';
	/**
	 * PayPal certificates rotate rarely; cache them for 24h.
	 */
	private const CERT_CACHE_TTL = 86400;
	/**
	 * Keeps an unauthenticated request from holding the worker on a slow fetch.
	 */
	private const CERT_FETCH_TIMEOUT = 10;
	private const HTTP_OK = 200;
	/** @var cache_interface */
	protected $cache;
	/** @var config */
	protected $config;

	/**
	 * Constructor
	 *
	 * @param cache_interface $cache  Cache driver (used to cache PayPal certificates)
	 * @param config          $config Config object
	 *
	 * @access public
	 */
	public function __construct(cache_interface $cache, config $config)
	{
		$this->cache = $cache;
		$this->config = $config;
	}

	/**
	 * Verify a webhook notification against the given webhook ID.
	 *
	 * @param string $raw_body   The raw (unparsed) request body
	 * @param array  $headers    Normalised PayPal headers (see webhook_listener::collect_headers())
	 * @param string $webhook_id The configured Webhook ID to verify against
	 *
	 * @return bool True if the signature is authentic.
	 * @access public
	 */
	public function is_valid(string $raw_body, array $headers, string $webhook_id): bool
	{
		if (empty($webhook_id))
		{
			return false;
		}

		foreach (['transmission_id', 'transmission_time', 'transmission_sig', 'cert_url', 'auth_algo'] as $key)
		{
			if (empty($headers[$key]))
			{
				return false;
			}
		}

		// PayPal always signs webhooks with SHA256withRSA; reject anything else.
		if ($headers['auth_algo'] !== self::PAYPAL_AUTH_ALGO)
		{
			return false;
		}

		// The certificate MUST come from PayPal's certificate endpoint over HTTPS.
		if (!$this->is_paypal_cert_url($headers['cert_url']))
		{
			return false;
		}

		$public_key = $this->get_public_key($headers['cert_url']);
		if ($public_key === false)
		{
			return false;
		}

		$expected_data = implode('|', [
			$headers['transmission_id'],
			$headers['transmission_time'],
			$webhook_id,
			sprintf('%u', crc32($raw_body)),
		]);

		$verified = openssl_verify(
			$expected_data,
			base64_decode($headers['transmission_sig']),
			$public_key,
			OPENSSL_ALGO_SHA256
		);

		if (PHP_VERSION_ID < 80000 && is_resource($public_key))
		{
			openssl_free_key($public_key);
		}

		return $verified === 1;
	}

	/**
	 * Ensure the certificate URL points to PayPal's certificate endpoint over HTTPS.
	 *
	 * @param string $url
	 *
	 * @return bool
	 * @access private
	 */
	private function is_paypal_cert_url(string $url): bool
	{
		// Each distinct URL triggers an outbound fetch and a cache entry, so reject any
		// component that can vary without changing the certificate served, even when empty.
		if (strpbrk($url, '?#') !== false)
		{
			return false;
		}

		$parts = parse_url($url);

		if ($parts === false || empty($parts['scheme']) || empty($parts['host']) || empty($parts['path']) || $parts['scheme'] !== 'https')
		{
			return false;
		}

		foreach (['user', 'pass', 'port'] as $component)
		{
			if (isset($parts[$component]))
			{
				return false;
			}
		}

		// cURL normalises dot segments, which would bypass the path prefix check.
		if (strpos($parts['path'], self::CERT_PATH_PREFIX) !== 0 || strpos($parts['path'], '..') !== false)
		{
			return false;
		}

		$host = strtolower($parts['host']);

		return $host === 'paypal.com' || substr($host, -11) === '.paypal.com';
	}

	/**
	 * Fetch the PayPal certificate and return its public key.
	 *
	 * The certificate is cached only once parsed, so an error page served by a
	 * PayPal host is never reused as a certificate.
	 *
	 * @param string $url
	 *
	 * @return resource|\OpenSSLAsymmetricKey|false The public key, or false on failure.
	 * @access private
	 */
	private function get_public_key(string $url)
	{
		// Non-cryptographic use: md5() only derives a deterministic, fixed-length
		// cache key from the URL; it is not used for any security purpose.
		$cache_key = '_ppde_paypal_cert_' . md5($url);

		$cached = $this->cache->get($cache_key);
		if ($cached !== false)
		{
			$public_key = openssl_pkey_get_public($cached);
			if ($public_key !== false)
			{
				return $public_key;
			}

			// Entries cached before parsing was enforced may hold a non-certificate body.
			$this->cache->destroy($cache_key);
		}

		if (!function_exists('curl_init'))
		{
			return false;
		}

		$ch = $this->curl_init_secure($url, self::CERT_FETCH_TIMEOUT);
		$cert = curl_exec($ch);
		$http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($cert === false || $cert === '' || $http_code !== self::HTTP_OK)
		{
			return false;
		}

		$public_key = openssl_pkey_get_public($cert);
		if ($public_key === false)
		{
			return false;
		}

		$this->cache->put($cache_key, $cert, self::CERT_CACHE_TTL);

		return $public_key;
	}
}
