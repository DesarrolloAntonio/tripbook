<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Sync;

use OCP\AppFramework\ORM\Attribute\Column;

/**
 * Entity -> API array, shared by REST and pull.
 *
 * Every #[Column] property is exported under its (camelCase) property name, except the
 * internal userId and fieldVersions. Dates are ISO 8601 in UTC.
 */
final class Serializer {
	private const array HIDDEN = ['userId' => true, 'fieldVersions' => true, 'syncedAlbumKey' => true];

	/** @return array<string, mixed> */
	public static function toArray(object $entity): array {
		$data = [];
		foreach ((new \ReflectionObject($entity))->getProperties() as $property) {
			$name = $property->getName();
			if (isset(self::HIDDEN[$name]) || $property->getAttributes(Column::class) === [] || !$property->isInitialized($entity)) {
				continue;
			}
			/** @psalm-suppress MixedAssignment */
			$value = $property->getValue($entity);
			if ($value instanceof \DateTimeInterface) {
				$value = \DateTimeImmutable::createFromInterface($value)
					->setTimezone(new \DateTimeZone('UTC'))
					->format(\DateTimeInterface::ATOM);
			}
			/** @psalm-suppress MixedAssignment */
			$data[$name] = $value;
		}
		return $data;
	}
}
