<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Sync\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Real HTTP requests against the Nextcloud test install, served by PHP's built-in web
 * server (started once for the class). This covers routing, the OCS envelope, basic auth,
 * the OCS-APIRequest CSRF exemption and the framework's parameter handling, which an
 * in-process controller call would skip. The server uses the same config and database as
 * the test process.
 */
final class SyncControllerTest extends TestCase {
	private const array TABLES = ['tripbook_memberships', 'tripbook_collections', 'tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users', 'tripbook_clients', 'tripbook_push_results'];
	private const string BASE = '/ocs/v2.php/apps/tripbook/api/v1/sync';

	/** @var resource|null */
	private static $server = null;
	private static string $origin = '';

	private string $userId;
	private string $otherUserId;
	private string $password;

	public static function setUpBeforeClass(): void {
		$root = \nextcloudRoot();
		$port = self::freePort();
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
			$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
			if ($socket !== false) {
				fclose($socket);
				return;
			}
			usleep(100_000);
		}
		self::fail('the PHP built-in web server did not start');
	}

	public static function tearDownAfterClass(): void {
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
	}

	private static function freePort(): int {
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		if ($socket === false) {
			self::fail('no free port');
		}
		$name = stream_socket_get_name($socket, false);
		fclose($socket);
		return (int)substr((string)$name, strrpos((string)$name, ':') + 1);
	}

	protected function setUp(): void {
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'sync-http-' . $suffix;
		$this->otherUserId = 'sync-http-other-' . $suffix;
		$this->password = 'Pw-' . bin2hex(random_bytes(16));
		$users = Server::get(IUserManager::class);
		$users->createUser($this->userId, $this->password);
		$users->createUser($this->otherUserId, $this->password);
	}

	protected function tearDown(): void {
		$users = Server::get(IUserManager::class);
		foreach ([$this->userId, $this->otherUserId] as $uid) {
			$users->get($uid)?->delete();
		}
		$connection = Server::get(IDBConnection::class);
		foreach (self::TABLES as $table) {
			$qb = $connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
	}

	/**
	 * @param array<string, mixed>|null $body JSON body
	 * @return array{status: int, meta: array<string, mixed>, data: mixed}
	 */
	private function request(string $method, string $path, ?array $body = null, ?string $user = null, bool $auth = true): array {
		$curl = curl_init(self::$origin . self::BASE . $path);
		$headers = ['OCS-APIRequest: true', 'Accept: application/json'];
		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
			curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
		}
		curl_setopt_array($curl, [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 60,
		]);
		if ($auth) {
			curl_setopt($curl, CURLOPT_USERPWD, ($user ?? $this->userId) . ':' . $this->password);
		}
		$raw = curl_exec($curl);
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$this->assertIsString($raw, curl_error($curl));
		/** @var array{ocs: array{meta: array<string, mixed>, data: mixed}} $json */
		$json = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		return ['status' => $status, 'meta' => $json['ocs']['meta'], 'data' => $json['ocs']['data']];
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, mixed>
	 */
	private static function mutation(int $mutationId, string $type, string $id, array $fields): array {
		return ['mutationId' => $mutationId, 'type' => $type, 'id' => $id, 'op' => 'upsert', 'baseVersion' => null, 'fields' => $fields];
	}

	public function testPushAndPullEndToEnd(): void {
		$clientId = Uuid::v7();
		$place = Uuid::v7();
		$collection = Uuid::v7();
		$membership = Uuid::v7();
		$batch = [
			self::mutation(1, 'place', $place, ['name' => 'Lago', 'latitude' => 40.5, 'longitude' => -3.25, 'tags' => ['agua']]),
			self::mutation(2, 'collection', $collection, ['name' => 'Norte']),
			self::mutation(3, 'membership', $membership, ['placeId' => $place, 'collectionId' => $collection]),
		];

		$push = $this->request('POST', '/push', ['clientId' => $clientId, 'mutations' => $batch]);

		$this->assertSame(200, $push['status']);
		$this->assertSame(200, $push['meta']['statuscode']);
		/** @var array{results: list<array<string, mixed>>, lastMutationId: int} $data */
		$data = $push['data'];
		$this->assertSame(3, $data['lastMutationId']);
		$this->assertSame(['applied', 'applied', 'applied'], array_column($data['results'], 'status'));
		$this->assertSame([1, 2, 3], array_column($data['results'], 'version'));

		$pull = $this->request('GET', '/pull?cursor=0&limit=500');
		$this->assertSame(200, $pull['status']);
		/** @var array<string, mixed> $page */
		$page = $pull['data'];
		$this->assertSame(3, $page['cursor']);
		$this->assertSame(0, $page['purgedVersion']);
		$this->assertFalse($page['hasMore']);
		$this->assertFalse($page['reset']);
		/** @var array{places: list<array<string, mixed>>, collections: list<array<string, mixed>>, memberships: list<array<string, mixed>>, photos: list<mixed>, travel: list<mixed>, settings: mixed} $changes */
		$changes = $page['changes'];
		$this->assertSame([$place], array_column($changes['places'], 'id'));
		$this->assertSame('Lago', $changes['places'][0]['name']);
		$this->assertEqualsWithDelta(40.5, $changes['places'][0]['latitude'], 1e-9);
		$this->assertSame(['agua'], $changes['places'][0]['tags']);
		$this->assertSame([$collection], array_column($changes['collections'], 'id'));
		$this->assertSame([['id' => $membership, 'placeId' => $place, 'collectionId' => $collection]], array_map(
			static fn (array $m): array => ['id' => $m['id'], 'placeId' => $m['placeId'], 'collectionId' => $m['collectionId']],
			$changes['memberships'],
		));
		$this->assertSame(['places' => [], 'collections' => [], 'memberships' => [], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []], $page['deleted']);

		// Same batch again (e.g. the response was lost): nothing is applied twice.
		$replay = $this->request('POST', '/push', ['clientId' => $clientId, 'mutations' => $batch]);
		$this->assertSame(200, $replay['status']);
		/** @var array{results: list<array<string, mixed>>, lastMutationId: int} $replayData */
		$replayData = $replay['data'];
		$this->assertSame([true, true, true], array_column($replayData['results'], 'replayed'));
		$this->assertSame([1, 2, 3], array_column($replayData['results'], 'version'), 'the original results');
		$this->assertSame(3, $replayData['lastMutationId']);

		// Delete the place: the membership goes with it, at the same version.
		$delete = $this->request('POST', '/push', ['clientId' => $clientId, 'mutations' => [
			['mutationId' => 4, 'type' => 'place', 'id' => $place, 'op' => 'delete', 'baseVersion' => 3, 'fields' => new \stdClass()],
		]]);
		$this->assertSame(200, $delete['status']);

		$next = $this->request('GET', '/pull?cursor=3');
		/** @var array<string, mixed> $nextPage */
		$nextPage = $next['data'];
		$this->assertSame(4, $nextPage['cursor']);
		$this->assertSame(['places' => [$place], 'collections' => [], 'memberships' => [$membership], 'photos' => [], 'categories' => [], 'trips' => [], 'stops' => [], 'tripPhotos' => [], 'checklistItems' => [], 'checklistTemplates' => [], 'bookings' => [], 'expenses' => []], $nextPage['deleted']);

		// The other user sees nothing.
		$other = $this->request('GET', '/pull', null, $this->otherUserId);
		/** @var array<string, mixed> $otherPage */
		$otherPage = $other['data'];
		$this->assertSame(0, $otherPage['cursor']);
		$this->assertSame([], $otherPage['changes']['places'] ?? null);
	}

	public function testTooManyMutationsIsBadRequest(): void {
		$mutations = [];
		for ($i = 1; $i <= 201; $i++) {
			$mutations[] = self::mutation($i, 'place', Uuid::v7(), ['name' => 'P' . $i]);
		}

		$response = $this->request('POST', '/push', ['clientId' => Uuid::v7(), 'mutations' => $mutations]);

		$this->assertSame(400, $response['status']);
		$this->assertIsArray($response['data']);
		$this->assertIsString($response['data']['message'] ?? null);
		$this->assertArrayHasKey('mutations', $response['data']['errors'] ?? []);

		$pull = $this->request('GET', '/pull');
		$this->assertSame(0, $pull['data']['cursor'] ?? null);
	}

	public function testExactly200MutationsAreAccepted(): void {
		$mutations = [];
		for ($i = 1; $i <= 200; $i++) {
			$mutations[] = self::mutation($i, 'collection', Uuid::v7(), ['name' => 'C' . $i]);
		}

		$response = $this->request('POST', '/push', ['clientId' => Uuid::v7(), 'mutations' => $mutations]);

		$this->assertSame(200, $response['status']);
		$this->assertSame(200, $response['data']['lastMutationId'] ?? null);
	}

	public function testOversizedPushIsPayloadTooLarge(): void {
		$mutations = [];
		// 25 places x ~95 KB description > 2 MiB MAX_PAYLOAD_BYTES while well under the 200-mutation limit.
		$bigText = str_repeat('a', 95_000);
		for ($i = 1; $i <= 25; $i++) {
			$mutations[] = self::mutation($i, 'place', Uuid::v7(), ['name' => 'P' . $i, 'description' => $bigText]);
		}

		$response = $this->request('POST', '/push', ['clientId' => Uuid::v7(), 'mutations' => $mutations]);

		$this->assertSame(413, $response['status']);
		$this->assertIsArray($response['data']);
		$this->assertArrayHasKey('body', $response['data']['errors'] ?? []);
		$this->assertSame(0, $this->request('GET', '/pull')['data']['cursor'] ?? null);
	}

	public function testMalformedPushIsBadRequest(): void {
		$response = $this->request('POST', '/push', ['clientId' => 'not-a-uuid', 'mutations' => [
			['mutationId' => 1, 'type' => 'place', 'id' => Uuid::v7(), 'op' => 'merge', 'fields' => []],
		]]);

		$this->assertSame(400, $response['status']);
		$this->assertIsArray($response['data']);
		$this->assertArrayHasKey('clientId', $response['data']['errors'] ?? []);
		$this->assertArrayHasKey('mutations.0.op', $response['data']['errors'] ?? []);
	}

	public function testClientOfAnotherUserIsForbidden(): void {
		$clientId = Uuid::v7();
		$first = $this->request('POST', '/push', ['clientId' => $clientId, 'mutations' => []], $this->otherUserId);
		$this->assertSame(200, $first['status']);

		$response = $this->request('POST', '/push', ['clientId' => $clientId, 'mutations' => [
			self::mutation(1, 'place', Uuid::v7(), ['name' => 'X']),
		]]);

		$this->assertSame(403, $response['status']);
		$this->assertSame(0, $this->request('GET', '/pull')['data']['cursor'] ?? null);
	}

	public function testPullRejectsInvalidParameters(): void {
		foreach (['limit=5x', 'cursor=abc', 'cursor=1.5', 'cursor=1e3', 'purgedVersion=abc'] as $query) {
			$response = $this->request('GET', '/pull?' . $query);
			$this->assertSame(400, $response['status'], $query);
			$this->assertIsString($response['data']['message'] ?? null, $query);
		}
		// Ranges are enforced by the framework from the docblock (400 without an OCS body);
		// "abc" is cast to 0 first, so it fails the limit range check.
		foreach (['limit=0', 'limit=1001', 'limit=abc', 'cursor=-1', 'purgedVersion=-1'] as $query) {
			$this->assertSame(400, $this->httpStatus('GET', '/pull?' . $query), $query);
		}
		foreach (['limit=1', 'limit=1000', 'cursor=0', 'cursor=0&limit=500', 'cursor=0&purgedVersion=0'] as $query) {
			$this->assertSame(200, $this->httpStatus('GET', '/pull?' . $query), $query);
		}
	}

	private function httpStatus(string $method, string $path): int {
		$curl = curl_init(self::$origin . self::BASE . $path);
		curl_setopt_array($curl, [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => ['OCS-APIRequest: true', 'Accept: application/json'],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 60,
			CURLOPT_USERPWD => $this->userId . ':' . $this->password,
		]);
		curl_exec($curl);
		return curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
	}

	public function testPullOfAFutureCursorRequestsReset(): void {
		$response = $this->request('GET', '/pull?cursor=99');

		$this->assertSame(200, $response['status']);
		$this->assertSame(['cursor' => 0, 'hasMore' => false, 'reset' => true], array_intersect_key((array)$response['data'], ['cursor' => 1, 'hasMore' => 1, 'reset' => 1]));
	}

	public function testRequiresLogin(): void {
		$this->assertSame(401, $this->request('GET', '/pull', null, null, false)['status']);
		$this->assertSame(401, $this->request('POST', '/push', ['clientId' => Uuid::v7(), 'mutations' => []], null, false)['status']);
	}
}
