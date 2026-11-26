<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Tests\Integration\Sync;

use OCA\Viajes\Db\PhotoRepository;
use OCA\Viajes\Db\PlaceRepository;
use OCA\Viajes\Sync\AfterCommit;
use OCA\Viajes\Sync\EntityWriter;
use OCA\Viajes\Sync\Mutation;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\TestCase;

final class EntityWriterCommitFailureTest extends TestCase {
	private IDBConnection $connection;
	private AfterCommit $afterCommit;
	private string $userId;

	protected function setUp(): void {
		$this->connection = Server::get(IDBConnection::class);
		$this->afterCommit = Server::get(AfterCommit::class);
		$this->userId = 'ewcommit-' . bin2hex(random_bytes(6));
	}

	protected function tearDown(): void {
		while ($this->connection->inTransaction()) {
			$this->connection->rollBack();
		}
		$this->afterCommit->discardSince(0);
		foreach (['viajes_photos', 'viajes_places', 'viajes_users'] as $table) {
			$qb = $this->connection->getQueryBuilder();
			$qb->delete($table)->where($qb->expr()->eq('user_id', $qb->createNamedParameter($this->userId)))->executeStatement();
		}
	}

	private static function uuid(): string {
		$hex = bin2hex(random_bytes(16));
		$hex[12] = '7';
		$hex[16] = dechex(8 | (hexdec($hex[16]) & 3));
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/** An EntityWriter whose connection forwards everything to the real one except commit(), which fails. */
	private function writerWithFailingCommit(): EntityWriter {
		$real = $this->connection;
		$failing = $this->createMock(IDBConnection::class);
		$failing->method('beginTransaction')->willReturnCallback(static fn () => $real->beginTransaction());
		$failing->method('rollBack')->willReturnCallback(static fn () => $real->rollBack());
		$failing->method('inTransaction')->willReturnCallback(static fn (): bool => $real->inTransaction());
		$failing->method('getQueryBuilder')->willReturnCallback(static fn () => $real->getQueryBuilder());
		$failing->method('commit')->willThrowException(new \RuntimeException('commit failed'));

		$reflection = new \ReflectionClass(EntityWriter::class);
		$constructor = $reflection->getConstructor();
		$this->assertNotNull($constructor);
		$arguments = [];
		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(\ReflectionNamedType::class, $type);
			$arguments[] = $type->getName() === IDBConnection::class ? $failing : Server::get($type->getName());
		}
		return $reflection->newInstanceArgs($arguments);
	}

	public function testFailedCommitDiscardsAfterCommitWork(): void {
		$writer = Server::get(EntityWriter::class);
		$placeId = self::uuid();
		$photoId = self::uuid();
		$this->assertSame('applied', $writer->apply($this->userId, new Mutation('place', $placeId, 'upsert', null, ['name' => 'P']))->status);
		$this->assertSame('applied', $writer->apply($this->userId, new Mutation('photo', $photoId, 'upsert', null, ['placeId' => $placeId]))->status);
		$photos = Server::get(PhotoRepository::class);
		$photo = $photos->findOwned($this->userId, $photoId);
		$this->assertNotNull($photo);
		$photo->fileId = 987654321;
		$photos->update($photo);

		$mark = $this->afterCommit->mark();
		try {
			$this->writerWithFailingCommit()->apply($this->userId, new Mutation('place', $placeId, 'delete', null, []));
			$this->fail('the commit error must propagate');
		} catch (\RuntimeException $e) {
			$this->assertSame('commit failed', $e->getMessage());
		}

		$this->assertSame($mark, $this->afterCommit->mark(), 'the trash task of the failed delete was discarded');
		$this->assertFalse($this->connection->inTransaction());
		$place = Server::get(PlaceRepository::class)->findOwned($this->userId, $placeId);
		$this->assertFalse($place?->deleted ?? true, 'the delete did not persist');
	}
}
