<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Real HTTP requests against the Nextcloud test install, served by PHP's built-in web
 * server (started once per test class). Covers routing, the OCS envelope, basic auth, the
 * CSRF exemption of OCS-APIRequest and the framework's parameter handling. Creates two
 * users per test and removes them and their rows afterwards.
 */
abstract class OcsHttpTestCase extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_shares', 'tripbook_trip_routes', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results'];
	protected const string BASE = '/ocs/v2.php/apps/tripbook/api/v1';

	/** @var resource|null */
	private static $server = null;
	private static string $origin = '';

	// Users are created once per class (password hashing is slow); tearDown empties their rows.
	protected static string $staticUserId = '';
	protected static string $staticOtherUserId = '';
	protected static string $staticPassword = '';

	protected string $userId;
	protected string $otherUserId;
	protected string $password;

	public static function setUpBeforeClass(): void {
		self::startServer();
		$suffix = bin2hex(random_bytes(6));
		self::$staticUserId = 'rest-http-' . $suffix;
		self::$staticOtherUserId = 'rest-http-other-' . $suffix;
		self::$staticPassword = 'Pw-' . bin2hex(random_bytes(16));
		$users = Server::get(IUserManager::class);
		$users->createUser(self::$staticUserId, self::$staticPassword);
		$users->createUser(self::$staticOtherUserId, self::$staticPassword);
	}

	public static function tearDownAfterClass(): void {
		$users = Server::get(IUserManager::class);
		foreach ([self::$staticUserId, self::$staticOtherUserId] as $uid) {
			$users->get($uid)?->delete();
		}
		self::stopServer();
	}

	private static function startServer(): void {
		$root = \nextcloudRoot();
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		if ($socket === false) {
			self::fail('no free port');
		}
		$name = (string)stream_socket_get_name($socket, false);
		fclose($socket);
		$port = (int)substr($name, strrpos($name, ':') + 1);

		$process = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			$root,
		);
		if (!is_resource($process)) {
			self::fail('could not start the PHP built-in web server');
		}
		self::$server = $process;
		// "localhost" is the install's trusted domain.
		self::$origin = 'http://localhost:' . $port;

		$deadline = microtime(true) + 15;
		while (microtime(true) < $deadline) {
			$probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
			if ($probe !== false) {
				fclose($probe);
				return;
			}
			usleep(100_000);
		}
		self::stopServer();
		self::fail('the PHP built-in web server did not start');
	}

	private static function stopServer(): void {
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
	}

	private static function isServerRunning(): bool {
		if (self::$server === null) {
			return false;
		}
		return proc_get_status(self::$server)['running'];
	}

	private static function restartServer(): void {
		self::stopServer();
		self::startServer();
	}

	protected function setUp(): void {
		$this->userId = self::$staticUserId;
		$this->otherUserId = self::$staticOtherUserId;
		$this->password = self::$staticPassword;
	}

	protected function tearDown(): void {
		$connection = Server::get(IDBConnection::class);
		foreach (self::TABLES as $table) {
			$qb = $connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/**
	 * @param string $path relative to the app's API base, or absolute when it starts with /ocs/
	 * @param array<string, mixed>|string|null $body JSON body, or a raw body (send its Content-Type in $headers)
	 * @param list<string> $headers extra request headers ("Name: value")
	 * @return array{status: int, headers: array<string, string>, data: mixed, body: string} body is the raw response
	 */
	protected function request(string $method, string $path, array|string|null $body = null, array $headers = [], ?string $user = null): array {
		$headers = [...$headers, 'OCS-APIRequest: true', 'Accept: application/json'];
		if (is_array($body)) {
			$headers[] = 'Content-Type: application/json';
			$body = json_encode($body, JSON_THROW_ON_ERROR);
		}
		$targetPath = (str_starts_with($path, '/ocs/') ? '' : self::BASE) . $path;
		['status' => $status, 'headers' => $responseHeaders, 'body' => $raw] = $this->send($method, $targetPath, $headers, $body, $user);
		// The framework rejects parameters outside their documented range with an empty body.
		if ($raw === '') {
			return ['status' => $status, 'headers' => $responseHeaders, 'data' => null, 'body' => ''];
		}
		/** @var array{ocs: array{data: mixed}} $json */
		$json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		return ['status' => $status, 'headers' => $responseHeaders, 'data' => $json['ocs']['data'], 'body' => $raw];
	}

	/**
	 * GET a binary response of the API (e.g. a preview), not decoded.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	protected function binary(string $path, ?string $user = null): array {
		return $this->send('GET', self::BASE . $path, ['OCS-APIRequest: true'], null, $user);
	}

	/**
	 * GET a page of the web interface (not the OCS API).
	 *
	 * @param string $path absolute path on the server, e.g. /apps/tripbook/map
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	protected function page(string $path): array {
		// Without the web server's rewrite rules, PHP's built-in server needs index.php in the URL.
		return $this->send('GET', '/index.php' . $path, ['Accept: text/html'], null, null);
	}

	/**
	 * Unauthenticated GET (no user credentials), for testing public share pages and endpoints.
	 *
	 * @param string $path absolute path on the server, e.g. /apps/tripbook/s/{token}
	 * @param list<string> $headers
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	protected function anonymous(string $path, array $headers = []): array {
		return $this->send('GET', '/index.php' . $path, $headers, null, '');
	}

	/**
	 * @param list<string> $headers
	 * @param ?string $user null for default test user, '' for unauthenticated request
	 * @return array{status: int, headers: array<string, string>, body: string} header names are lower case
	 */
	private function send(string $method, string $path, array $headers, ?string $body, ?string $user): array {
		if (!self::isServerRunning()) {
			self::restartServer();
		}
		for ($attempt = 0; $attempt < 2; $attempt++) {
			$curl = curl_init(self::$origin . $path);
			if ($body !== null) {
				curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
			}
			$responseHeaders = [];
			$options = [
				CURLOPT_CUSTOMREQUEST => $method,
				CURLOPT_HTTPHEADER => $headers,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 60,
				CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
					$parts = explode(':', $line, 2);
					if (count($parts) === 2) {
						$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
					}
					return strlen($line);
				},
			];
			if ($user !== '') {
				$options[CURLOPT_USERPWD] = ($user ?? $this->userId) . ':' . $this->password;
			}
			curl_setopt_array($curl, $options);
			$raw = curl_exec($curl);
			if (is_string($raw)) {
				return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => $responseHeaders, 'body' => $raw];
			}
			$errno = curl_errno($curl);
			$error = curl_error($curl);
			// PHP 8.3's built-in CLI server occasionally exits mid-suite; restart it once for
			// connection failures (request never arrived) or empty replies on safe read methods.
			if ($attempt === 0 && !self::isServerRunning()) {
				self::restartServer();
				$canRetry = $errno === CURLE_COULDNT_CONNECT
					|| ($errno === CURLE_GOT_NOTHING && in_array($method, ['GET', 'HEAD', 'OPTIONS'], true));
				if ($canRetry) {
					continue;
				}
			}
			self::fail($error);
		}
		self::fail('unreachable');
	}
}
