<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Uuid;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\TestCase;

/**
 * Real HTTP requests (PHP built-in web server, as in SyncControllerTest): raw-body upload,
 * OCS status codes and the binary preview response.
 */
final class PhotoControllerTest extends TestCase {
	private const array TABLES = ['tripbook_photos', 'tripbook_places', 'tripbook_travel', 'tripbook_users'];
	/** Room left in the quota, less than the photo needs but enough for the folders. */
	private const int ROOM_BYTES = 200;
	private const string BASE = '/ocs/v2.php/apps/tripbook/api/v1/photos';

	/** @var resource|null */
	private static $server = null;
	private static string $origin = '';

	private string $userId;
	private string $otherUserId;
	private string $password;

	public static function setUpBeforeClass(): void {
		$root = \nextcloudRoot();
		$socket = stream_socket_server('tcp://127.0.0.1:0');
		self::assertIsResource($socket);
		$name = (string)stream_socket_get_name($socket, false);
		fclose($socket);
		$port = (int)substr($name, strrpos($name, ':') + 1);
		$process = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root],
			[0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			$pipes,
			$root,
		);
		self::assertIsResource($process, 'could not start the PHP built-in web server');
		self::$server = $process;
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
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}
	}

	protected function setUp(): void {
		\OC_Util::tearDownFS(); // see PhotoServiceTest::setUp()
		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'photo-http-' . $suffix;
		$this->otherUserId = 'photo-http-other-' . $suffix;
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

	/** A place with one photo row (no content yet); returns the photo id. */
	private function photo(?string $userId = null): string {
		$writer = Server::get(EntityWriter::class);
		$place = Uuid::v7();
		$photo = Uuid::v7();
		$this->assertSame('applied', $writer->apply($userId ?? $this->userId, new Mutation('place', $place, 'upsert', null, ['name' => 'P']))->status);
		$this->assertSame('applied', $writer->apply($userId ?? $this->userId, new Mutation('photo', $photo, 'upsert', null, ['placeId' => $place]))->status);
		return $photo;
	}

	private static function png(): string {
		$image = imagecreatetruecolor(300, 200);
		imagefill($image, 0, 0, 0x3366cc);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	/** A PNG of several kilobytes (noise does not compress). */
	private static function noisyPng(): string {
		$image = imagecreatetruecolor(64, 64);
		for ($x = 0; $x < 64; $x++) {
			for ($y = 0; $y < 64; $y++) {
				imagesetpixel($image, $x, $y, random_int(0, 0xFFFFFF));
			}
		}
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	/**
	 * @param list<string> $headers
	 * @return array{status: int, type: string, body: string}
	 */
	private function request(string $method, string $path, ?string $body = null, array $headers = []): array {
		$curl = curl_init(self::$origin . self::BASE . $path);
		curl_setopt_array($curl, [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => ['OCS-APIRequest: true', 'Accept: application/json', 'Expect:', ...$headers],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 120,
			CURLOPT_USERPWD => $this->userId . ':' . $this->password,
		]);
		if ($body !== null) {
			curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
		}
		$raw = curl_exec($curl);
		$this->assertIsString($raw, curl_error($curl));
		return [
			'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
			'type' => (string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
			'body' => $raw,
		];
	}

	/** @return array<string, mixed> ocs.data */
	private static function data(string $body): array {
		/** @var array{ocs: array{data: array<string, mixed>}} $json */
		$json = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
		return $json['ocs']['data'];
	}

	public function testUploadThenPreview(): void {
		$photo = $this->photo();

		$noFile = $this->request('GET', '/' . $photo . '/preview');
		$this->assertSame(404, $noFile['status']);

		$upload = $this->request('PUT', '/' . $photo . '/content', self::png(), ['Content-Type: image/png']);
		$this->assertSame(200, $upload['status'], $upload['body']);
		$data = self::data($upload['body']);
		$this->assertSame($photo, $data['id']);
		$this->assertIsInt($data['fileId']);
		$this->assertSame('image/png', $data['mime']);

		// Nextcloud rounds preview sizes up to a power of four, at least 64.
		$preview = $this->request('GET', '/' . $photo . '/preview?x=64&y=64');
		$this->assertSame(200, $preview['status']);
		$this->assertStringStartsWith('image/', $preview['type']);
		$size = getimagesizefromstring($preview['body']);
		$this->assertIsArray($size);
		$this->assertSame(64, max($size[0], $size[1]));

		$this->assertSame(400, $this->request('GET', '/' . $photo . '/preview?x=4096')['status']);
	}

	public function testAnImageIsStoredAsWhatItsBytesSay(): void {
		$photo = $this->photo();

		$mislabelled = $this->request('PUT', '/' . $photo . '/content', self::png(), ['Content-Type: image/jpeg']);

		$this->assertSame(200, $mislabelled['status'], $mislabelled['body']);
		$this->assertSame('image/png', self::data($mislabelled['body'])['mime']);
	}

	public function testUploadErrors(): void {
		$photo = $this->photo();
		$foreign = $this->photo($this->otherUserId);

		$type = $this->request('PUT', '/' . $photo . '/content', 'hello', ['Content-Type: text/plain']);
		$this->assertSame(415, $type['status'], $type['body']);
		$this->assertArrayHasKey('Content-Type', (array)self::data($type['body'])['errors']);

		$disguised = $this->request('PUT', '/' . $photo . '/content', '<?php echo 1;', ['Content-Type: image/png']);
		$this->assertSame(415, $disguised['status'], 'the bytes are no image, whatever the header says');

		$big = $this->request('PUT', '/' . $photo . '/content', str_repeat("\0", PhotoService::MAX_BYTES + 1), ['Content-Type: image/jpeg']);
		$this->assertSame(413, $big['status'], $big['body']);

		foreach ([$foreign, Uuid::v7()] as $id) {
			$this->assertSame(404, $this->request('PUT', '/' . $id . '/content', self::png(), ['Content-Type: image/png'])['status']);
			$this->assertSame(404, $this->request('GET', '/' . $id . '/preview')['status']);
		}

		$stored = Server::get(\OCA\Tripbook\Db\PhotoRepository::class)->findOwned($this->userId, $photo);
		$this->assertNotNull($stored);
		$this->assertNull($stored->fileId, 'rejected uploads store nothing');
	}

	public function testUploadOverTheQuotaIs507AndLeavesNoFile(): void {
		$photo = $this->photo();
		$user = Server::get(IUserManager::class)->get($this->userId);
		$this->assertNotNull($user);
		$used = Server::get(IRootFolder::class)->getUserFolder($this->userId)->getSize();
		$user->setQuota((string)($used + self::ROOM_BYTES));

		$upload = $this->request('PUT', '/' . $photo . '/content', self::noisyPng(), ['Content-Type: image/png']);

		$this->assertSame(507, $upload['status'], $upload['body']);
		$stored = Server::get(PhotoRepository::class)->findOwned($this->userId, $photo);
		$this->assertNull($stored?->fileId);
		$this->assertSame([], $this->storedPhotoFiles());
	}

	public function testUploadWithNoRoomEvenForTheFolderIs507AndCreatesNothing(): void {
		$photo = $this->photo();
		$user = Server::get(IUserManager::class)->get($this->userId);
		$this->assertNotNull($user);
		$root = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		$user->setQuota((string)$root->getSize());

		try {
			$upload = $this->request('PUT', '/' . $photo . '/content', self::noisyPng(), ['Content-Type: image/png']);
		} finally {
			$user->setQuota('none');
		}

		$this->assertSame(507, $upload['status'], $upload['body']);
		$this->assertFalse($root->nodeExists('Tripbook'), 'no photo folder is created');
	}

	/** @return list<string> names of the files below the user's photo folder (the .nomedia marker aside) */
	private function storedPhotoFiles(): array {
		$root = Server::get(IRootFolder::class)->getUserFolder($this->userId);
		return $root->nodeExists('Tripbook') ? self::filesBelow($root->get('Tripbook')) : [];
	}

	/** @return list<string> */
	private static function filesBelow(Node $node): array {
		if ($node instanceof File) {
			return $node->getName() === PhotoFiles::NOMEDIA ? [] : [$node->getName()];
		}
		$names = [];
		if ($node instanceof Folder) {
			foreach ($node->getDirectoryListing() as $child) {
				$names = [...$names, ...self::filesBelow($child)];
			}
		}
		return $names;
	}
}
