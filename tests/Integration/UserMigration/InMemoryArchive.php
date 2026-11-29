<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\UserMigration;

use OCP\Files\Folder;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;

/**
 * A user export held in memory: the destination of an export that is then read back as the
 * source of an import (the user migration app's own implementations work on a zip file).
 */
final class InMemoryArchive implements IExportDestination, IImportSource {
	/** @var array<string, string> */
	public array $files = [];
	/** @var array<string, int> */
	private array $versions = [];

	#[\Override]
	public function addFileContents(string $path, string $content): void {
		$this->files[$path] = $content;
	}

	#[\Override]
	public function addFileAsStream(string $path, $stream): void {
		$this->files[$path] = (string)stream_get_contents($stream);
	}

	#[\Override]
	public function copyFolder(Folder $folder, string $destinationPath, ?callable $nodeFilter = null): void {
		throw new \LogicException('Tripbook exports no folders');
	}

	#[\Override]
	public function setMigratorVersions(array $versions): void {
		$this->versions = $versions;
	}

	#[\Override]
	public function getFileContents(string $path): string {
		return $this->files[$path] ?? throw new \RuntimeException('No ' . $path . ' in the archive');
	}

	#[\Override]
	public function getFileAsStream(string $path) {
		$stream = fopen('php://temp', 'r+b');
		fwrite($stream, $this->getFileContents($path));
		rewind($stream);
		return $stream;
	}

	#[\Override]
	public function getFolderListing(string $path): array {
		return [];
	}

	#[\Override]
	public function pathExists(string $path): bool {
		return isset($this->files[$path]);
	}

	#[\Override]
	public function copyToFolder(Folder $destination, string $sourcePath): void {
		throw new \LogicException('Tripbook imports no folders');
	}

	#[\Override]
	public function getMigratorVersions(): array {
		return $this->versions;
	}

	#[\Override]
	public function getMigratorVersion(string $migrator): ?int {
		return $this->versions[$migrator] ?? null;
	}

	#[\Override]
	public function getOriginalUid(): string {
		return 'source';
	}

	#[\Override]
	public function close(): void {
	}
}
