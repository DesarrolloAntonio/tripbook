<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\PhotoRepository;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\NotFound;
use OCA\Tripbook\Exception\TooLarge;
use OCA\Tripbook\Exception\UpstreamFailed;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Http\FileDownloader;
use OCA\Tripbook\Service\CommonsImporter;
use OCA\Tripbook\Service\PhotoService;
use OCA\Tripbook\Sync\AfterCommit;
use OCA\Tripbook\Sync\EntityWriter;
use OCA\Tripbook\Sync\Mutation;
use OCA\Tripbook\Sync\Validator\PhotoValidator;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/** Never touches the network: the HTTP client is a mock that serves fixture bytes. */
final class CommonsImporterTest extends TestCase {
	private const array TABLES = ['tripbook_photos', 'tripbook_places', 'tripbook_users'];
	private const string FULL_URL = 'https://upload.wikimedia.org/wikipedia/commons/a/a8/Tower.png';
	private const string PAGE_URL = 'https://commons.wikimedia.org/wiki/File:Tower.png';

	private IDBConnection $connection;
	private IClient&MockObject $client;
	private CommonsImporter $importer;
	private string $userId;
	private string $placeId;
	/** @var list<array{url: string, options: array<string, mixed>}> */
	private array $requests = [];

	protected function setUp(): void {
		// Like PhotoServiceTest: a fresh filesystem setup so the new user gets a trash bin.
		\OC_Util::tearDownFS();
		$this->connection = Server::get(IDBConnection::class);
		$this->client = $this->createMock(IClient::class);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($this->client);
		$this->importer = new CommonsImporter(
			Server::get(PlaceRepository::class),
			Server::get(PhotoRepository::class),
			Server::get(PhotoValidator::class),
			Server::get(EntityWriter::class),
			Server::get(PhotoService::class),
			new FileDownloader($clients, Server::get(IAppManager::class)),
		);
		$this->userId = 'commons-' . bin2hex(random_bytes(6));
		Server::get(IUserManager::class)->createUser($this->userId, 'Pw-' . bin2hex(random_bytes(16)));
		$this->placeId = $this->uuid();
		$result = Server::get(EntityWriter::class)->apply($this->userId, new Mutation('place', $this->placeId, Mutation::UPSERT, null, ['name' => 'Tower']));
		$this->assertSame('applied', $result->status);
	}

	protected function tearDown(): void {
		Server::get(AfterCommit::class)->discardSince(0);
		Server::get(IUserManager::class)->get($this->userId)?->delete();
		foreach (self::TABLES as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId, IQueryBuilder::PARAM_STR)))
				->executeStatement();
		}
	}

	private function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** @return array{fullUrl: string, pageUrl: string, author: string, license: string} */
	private static function suggestion(string $fullUrl = self::FULL_URL): array {
		return ['fullUrl' => $fullUrl, 'pageUrl' => self::PAGE_URL, 'author' => 'Jane Doe', 'license' => 'CC BY-SA 4.0'];
	}

	private static function png(): string {
		$image = imagecreatetruecolor(16, 16);
		imagefill($image, 0, 0, 0x3366cc);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}

	/**
	 * Every GET answers 200 with a fresh stream of the body; the requests are recorded.
	 *
	 * @param \Closure(): resource $body
	 */
	private function serve(\Closure $body, string $contentLength = ''): void {
		$this->client->method('get')->willReturnCallback(function (string $url, array $options) use ($body, $contentLength): IResponse {
			$this->requests[] = ['url' => $url, 'options' => $options];
			$response = $this->createMock(IResponse::class);
			$response->method('getStatusCode')->willReturn(200);
			$response->method('getBody')->willReturn($body());
			$response->method('getHeader')->willReturnCallback(static fn (string $name): string => strtolower($name) === 'content-length' ? $contentLength : '');
			return $response;
		});
	}

	/** @return \Closure(): resource */
	private static function bytes(string $bytes): \Closure {
		return static function () use ($bytes) {
			$stream = fopen('php://temp', 'w+b');
			self::assertIsResource($stream);
			fwrite($stream, $bytes);
			rewind($stream);
			return $stream;
		};
	}

	private function livePhotoCount(): int {
		return count(Server::get(PhotoRepository::class)->findLiveByPlace($this->userId, $this->placeId));
	}

	/** @param callable(): mixed $import */
	private function assertRejected(string $exception, callable $import): void {
		try {
			$import();
			$this->fail('expected ' . $exception);
		} catch (\Throwable $e) {
			$this->assertInstanceOf($exception, $e);
		}
		$this->assertSame(0, $this->livePhotoCount(), 'a rejected import creates no photo');
	}

	public function testRejectsNonWikimediaHost(): void {
		$this->client->expects($this->never())->method('get');

		foreach ([
			'https://example.org/Tower.png',
			'http://upload.wikimedia.org/Tower.png',
			'https://upload.wikimedia.org.example.org/Tower.png',
			'https://user@upload.wikimedia.org/Tower.png',
			'https://upload.wikimedia.org:8443/Tower.png',
			'//upload.wikimedia.org/Tower.png',
		] as $url) {
			$this->assertRejected(ValidationFailed::class, fn () => $this->importer->import($this->userId, $this->placeId, self::suggestion($url)));
		}
	}

	public function testRejectsTooLarge(): void {
		// A PNG header followed by more than the limit, with a Content-Length that lies.
		$this->serve(static function () {
			$stream = fopen('php://temp', 'w+b');
			self::assertIsResource($stream);
			fwrite($stream, self::png());
			$chunk = str_repeat("\0", 1024 * 1024);
			for ($written = 0; $written <= PhotoService::MAX_BYTES; $written += strlen($chunk)) {
				fwrite($stream, $chunk);
			}
			rewind($stream);
			return $stream;
		}, '1000');

		$this->assertRejected(TooLarge::class, fn () => $this->importer->import($this->userId, $this->placeId, self::suggestion()));
	}

	public function testRejectsTooLargeDeclaredLength(): void {
		$this->serve(self::bytes(self::png()), (string)(PhotoService::MAX_BYTES + 1));

		$this->assertRejected(TooLarge::class, fn () => $this->importer->import($this->userId, $this->placeId, self::suggestion()));
	}

	public function testRejectsNonImage(): void {
		$this->serve(self::bytes('<html>not an image</html>'));

		$this->assertRejected(ValidationFailed::class, fn () => $this->importer->import($this->userId, $this->placeId, self::suggestion()));
	}

	public function testRejectsMissingLicense(): void {
		$this->client->expects($this->never())->method('get');

		$this->assertRejected(ValidationFailed::class, fn () => $this->importer->import($this->userId, $this->placeId, [...self::suggestion(), 'license' => ' ']));
	}

	public function testDownloadFailureIsUpstreamFailed(): void {
		$this->client->method('get')->willThrowException(new \RuntimeException('connection refused'));

		$this->assertRejected(UpstreamFailed::class, fn () => $this->importer->import($this->userId, $this->placeId, self::suggestion()));
	}

	public function testUnknownPlaceIsNotFound(): void {
		$this->client->expects($this->never())->method('get');

		$this->assertRejected(NotFound::class, fn () => $this->importer->import($this->userId, $this->uuid(), self::suggestion()));
	}

	public function testImportsWithAttribution(): void {
		$this->serve(self::bytes(self::png()));

		$photo = $this->importer->import($this->userId, $this->placeId, self::suggestion());

		$this->assertCount(1, $this->requests);
		['url' => $url, 'options' => $options] = $this->requests[0];
		$this->assertSame(self::FULL_URL, $url);
		$this->assertTrue($options['stream']);
		$this->assertFalse($options['allow_redirects'], 'a redirect could leave upload.wikimedia.org');
		$this->assertSame(['allow_local_address' => false], $options['nextcloud']);
		$this->assertSame($this->placeId, $photo->placeId);
		$this->assertSame('Jane Doe, CC BY-SA 4.0', $photo->attribution);
		$this->assertSame(self::PAGE_URL, $photo->sourceUrl);
		$this->assertSame('image/png', $photo->mime);
		$this->assertNotNull($photo->fileId);
		$this->assertSame(1, $this->livePhotoCount());
	}

	public function testImportsAfterTheExistingPhotos(): void {
		$this->serve(self::bytes(self::png()));

		$first = $this->importer->import($this->userId, $this->placeId, [...self::suggestion(), 'author' => '']);
		$this->assertSame('CC BY-SA 4.0', $first->attribution, 'no author, license only');
		$second = $this->importer->import($this->userId, $this->placeId, self::suggestion());

		$this->assertSame([0, 1], [$first->position, $second->position]);
	}
}
