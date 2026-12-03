<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Db\PlaceRepository;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\IDBConnection;

/**
 * Renames or removes a tag on every live place of a user that carries it.
 *
 * Tags only exist inside places, so this is a change of the `tags` field of each of those
 * places, all stamped with one version in one transaction, as a cascade would. Tags are
 * compared ignoring case, as everywhere else. Renaming to a tag a place already has merges
 * the two: the place keeps one of them, where the first one was.
 */
final class TagRewriter {
	private const string FIELD = 'tags';

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly IDBConnection $connection,
		private readonly VersionClock $clock,
		private readonly RowStamper $stamper,
		private readonly PlaceRepository $places,
	) {
	}

	/**
	 * @return int the number of places changed
	 * @throws ValidationFailed when the new name is not a valid tag
	 */
	public function rename(string $userId, string $tag, string $name): int {
		$name = trim($name);
		$length = mb_strlen($name);
		if ($length < 1 || $length > PlaceValidator::MAX_TAG_LENGTH) {
			throw new ValidationFailed(['name' => 'must be 1-' . PlaceValidator::MAX_TAG_LENGTH . ' characters']);
		}
		return $this->rewrite($userId, $tag, $name);
	}

	/** @return int the number of places changed */
	public function remove(string $userId, string $tag): int {
		return $this->rewrite($userId, $tag, null);
	}

	/** @param ?string $name the new spelling of the tag; null drops it */
	private function rewrite(string $userId, string $tag, ?string $name): int {
		$this->connection->beginTransaction();
		try {
			// First, so that its row lock orders this write after any concurrent one of the user.
			$version = $this->clock->next($userId);
			$changed = 0;
			foreach ($this->places->findLiveWithTag($userId, $tag) as $place) {
				$tags = self::rewritten($place->tags, mb_strtolower($tag), $name);
				if ($tags !== $place->tags) {
					$place->tags = $tags;
					$this->stamper->stamp($place, $version, [self::FIELD]);
					$this->places->update($place);
					$changed++;
				}
			}
		} catch (\Throwable $e) {
			$this->connection->rollBack();
			throw $e;
		}
		if ($changed === 0) {
			// Nothing written: give the version back.
			$this->connection->rollBack();
		} else {
			$this->connection->commit();
		}
		return $changed;
	}

	/**
	 * @param array<array-key, mixed> $tags
	 * @return list<string>
	 */
	private static function rewritten(array $tags, string $wanted, ?string $name): array {
		$result = [];
		$seen = [];
		/** @psalm-suppress MixedAssignment */
		foreach ($tags as $tag) {
			if (!is_string($tag)) {
				continue;
			}
			if (mb_strtolower($tag) === $wanted) {
				if ($name === null) {
					continue;
				}
				$tag = $name;
			}
			$key = mb_strtolower($tag);
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$result[] = $tag;
			}
		}
		return $result;
	}
}
