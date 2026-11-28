<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Service;

use OCA\Tripbook\Db\UserStateRepository;
use OCA\Tripbook\Exception\FileLocked;
use OCA\Tripbook\Exception\QuotaExceeded;
use OCA\Tripbook\Service\PhotoFiles;
use OCA\Tripbook\Sync\AfterCommit;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\LockNotAcquiredException;
use OCP\Files\NotEnoughSpaceException;
use OCP\Lock\LockedException;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class PhotoFilesTest extends TestCase {
	/** @return iterable<string, array{\Throwable, class-string<\Throwable>}> */
	public static function storageFailures(): iterable {
		yield 'quota' => [new NotEnoughSpaceException(), QuotaExceeded::class];
		yield 'locked' => [new LockedException('photo.jpg'), FileLocked::class];
		yield 'not acquired' => [new LockNotAcquiredException('photo.jpg', 1), FileLocked::class];
	}

	/** @param class-string<\Throwable> $expected */
	#[DataProvider('storageFailures')]
	public function testStoreTranslatesStorageFailures(\Throwable $failure, string $expected): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('newFolder')->willReturnSelf();
		// The folder marker already exists, so newFile() is only called for the photo itself.
		$folder->method('nodeExists')->willReturnCallback(static fn (string $name): bool => $name === PhotoFiles::NOMEDIA);
		$folder->method('newFile')->willThrowException($failure);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		$files = new PhotoFiles($root, Server::get(UserStateRepository::class), Server::get(AfterCommit::class), new NullLogger());

		$stream = fopen('php://memory', 'r+b');
		$this->assertIsResource($stream);
		$this->expectException($expected);
		$files->store('alice', 'place', 'photo', 'image/jpeg', $stream);
	}
}
