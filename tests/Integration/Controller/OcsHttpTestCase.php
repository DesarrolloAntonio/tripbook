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
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results'];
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
		$root = getenv('NEXTCLOUD_ROOT') ?: (getenv('HOME') . '/nc35');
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
		$suffix = bin2hex(random_bytes(6));
		self::$staticUserId = 'rest-http-' . $suffix;
		self::$staticOtherUserId = 'rest-http-other-' . $suffix;
		self::$staticPassword = 'Pw-' . bin2hex(random_bytes(16));
		$users = Server::get(IUserManager::class);
		$users->createUser(self::$staticUserId, self::$staticPassword);
		$users->createUser(self::$staticOtherUserId, self::$staticPassword);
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
		self::fail('the PHP built-in web server did not start');
	}

	public static function tearDownAfterClass(): void {
		$users = Server::get(IUserManager::class);
		foreach ([self::$staticUserId, self::$staticOtherUserId] as $uid) {
			$users->get($uid)?->delete();
		}
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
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

	protected static function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/**
	 * @param string $path relative to the app's API base, or absolute when it starts with /ocs/
	 * @param array<string, mixed>|string|null $body JSON body, or a raw body (send its Content-Type in $headers)
	 * @param list<string> $headers extra request headers ("Name: value")
	 * @return array{status: int, headers: array<string, string>, data: mixed, body: string} body is the raw response
	 */
	protected function request(string $method, string $path, array|string|null $body = null, array $headers = [], ?string $user = null): array {
		$curl = curl_init(self::$origin . (str_starts_with($path, '/ocs/') ? '' : self::BASE) . $path);
		$headers = [...$headers, 'OCS-APIRequest: true', 'Accept: application/json'];
		if (is_string($body)) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
		} elseif ($body !== null) {
			$headers[] = 'Content-Type: application/json';
			curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
		}
		$responseHeaders = [];
		curl_setopt_array($curl, [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 60,
			CURLOPT_USERPWD => ($user ?? $this->userId) . ':' . $this->password,
			CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
				$parts = explode(':', $line, 2);
				if (count($parts) === 2) {
					$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
				}
				return strlen($line);
			},
		]);
		$raw = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$this->assertIsString($raw, curl_error($curl));
		// The framework rejects parameters outside their documented range with an empty body.
		if ($raw === '') {
			return ['status' => $status, 'headers' => $responseHeaders, 'data' => null, 'body' => ''];
		}
		/** @var array{ocs: array{data: mixed}} $json */
		$json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		return ['status' => $status, 'headers' => $responseHeaders, 'data' => $json['ocs']['data'], 'body' => $raw];
	}
}
