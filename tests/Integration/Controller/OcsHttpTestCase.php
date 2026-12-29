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
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_categories', 'tripbook_trips', 'tripbook_trip_shares', 'tripbook_trip_routes', 'tripbook_trip_checklists', 'tripbook_checklist_templates', 'tripbook_trip_bookings', 'tripbook_trip_expenses', 'tripbook_trip_photos', 'tripbook_stops', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results'];
	protected const string BASE = '/ocs/v2.php/apps/tripbook/api/v1';
	private const int SERVER_LOG_TAIL_LINES = 40;
	private const int SERVER_LOG_MAX_BYTES = 4096;

	/** @var resource|null */
	private static $server = null;
	private static int $port = 0;
	private static string $origin = '';
	private static ?string $serverLog = null;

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

		$logFile = tempnam(sys_get_temp_dir(), 'tripbook-http-');
		if ($logFile === false) {
			self::fail('could not create a log file for the PHP built-in web server');
		}
		self::$serverLog = $logFile;

		$process = proc_open(
			[PHP_BINARY, '-d', 'log_errors=1', '-d', 'display_errors=0', '-d', 'error_log=' . $logFile, '-S', '127.0.0.1:' . $port, '-t', $root],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']],
			$pipes,
			$root,
		);
		if (!is_resource($process)) {
			self::stopServer();
			self::fail('could not start the PHP built-in web server');
		}
		self::$server = $process;
		self::$port = $port;
		// "localhost" is the install's trusted domain.
		self::$origin = 'http://localhost:' . $port;

		$deadline = microtime(true) + 15;
		while (microtime(true) < $deadline) {
			if (self::isPortOpen()) {
				return;
			}
			if (!self::isServerRunning()) {
				break;
			}
			usleep(100_000);
		}
		$details = self::serverDiagnostics();
		self::stopServer();
		self::fail("the PHP built-in web server did not start\n" . $details);
	}

	private static function stopServer(): void {
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
		self::$port = 0;
		if (self::$serverLog !== null) {
			if (is_file(self::$serverLog)) {
				unlink(self::$serverLog);
			}
			self::$serverLog = null;
		}
	}

	private static function isServerRunning(): bool {
		if (self::$server === null) {
			return false;
		}
		return proc_get_status(self::$server)['running'];
	}

	private static function isPortOpen(): bool {
		if (self::$port <= 0) {
			return false;
		}
		$probe = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.2);
		if ($probe === false) {
			return false;
		}
		fclose($probe);
		return true;
	}

	private static function restartServer(): void {
		self::stopServer();
		self::startServer();
	}

	private static function serverDiagnostics(): string {
		$portOpen = self::isPortOpen();
		$status = self::$server !== null ? proc_get_status(self::$server) : null;
		// A dying process closes its socket slightly before waitpid() can reap it; wait briefly so
		// signaled/termsig/exitcode are captured when the server has just crashed.
		if ($status !== null && $status['running'] && !$portOpen && self::$server !== null) {
			usleep(100_000);
			$status = proc_get_status(self::$server);
		}

		$summary = $status === null
			? 'server: none'
			: sprintf(
				'server: pid=%d running=%s signaled=%s termsig=%d exitcode=%d portOpen=%s',
				$status['pid'],
				$status['running'] ? 'true' : 'false',
				$status['signaled'] ? 'true' : 'false',
				$status['termsig'],
				$status['exitcode'],
				$portOpen ? 'true' : 'false',
			);

		$logTail = self::readServerLogTail();
		return $logTail === ''
			? $summary . "\nserver log: (empty)"
			: $summary . "\nserver log (last " . self::SERVER_LOG_TAIL_LINES . " lines):\n" . $logTail;
	}

	private static function readServerLogTail(): string {
		if (self::$serverLog === null || !is_file(self::$serverLog)) {
			return '';
		}
		$raw = file_get_contents(self::$serverLog);
		if ($raw === false || trim($raw) === '') {
			return '';
		}
		if (strlen($raw) > self::SERVER_LOG_MAX_BYTES * 2) {
			$raw = substr($raw, -self::SERVER_LOG_MAX_BYTES * 2);
		}
		$lines = preg_split('/\R/', trim($raw)) ?: [];
		$tail = implode("\n", array_slice($lines, -self::SERVER_LOG_TAIL_LINES));
		if (strlen($tail) > self::SERVER_LOG_MAX_BYTES) {
			$tail = substr($tail, -self::SERVER_LOG_MAX_BYTES);
		}
		return self::redact($tail);
	}

	private static function redact(string $text): string {
		if (self::$staticPassword !== '') {
			$text = str_replace(self::$staticPassword, '<redacted>', $text);
		}
		$text = (string)preg_replace('/\/s\/[A-Za-z0-9_-]{16,}/', '/s/<token>', $text);
		return (string)preg_replace('/(Authorization:\s*)\S+(?:\s+\S+)?/i', '$1<redacted>', $text);
	}

	protected function setUp(): void {
		if (!self::isServerRunning() || !self::isPortOpen()) {
			self::restartServer();
		}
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
	 * GET a binary response of the API (e.g. a preview or attachment), not decoded.
	 *
	 * @param list<string> $headers extra request headers ("Name: value")
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	protected function binary(string $path, ?string $user = null, array $headers = []): array {
		return $this->send('GET', self::BASE . $path, [...$headers, 'OCS-APIRequest: true'], null, $user);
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
		self::fail(sprintf(
			"HTTP %s %s failed (curl %d: %s)\n%s",
			$method,
			self::redact($path),
			$errno,
			$error,
			self::serverDiagnostics(),
		));
	}
}
