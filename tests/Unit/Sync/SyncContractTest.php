<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Controller\ImmichController;
use OCA\Tripbook\Controller\PlaceController;
use OCA\Tripbook\Controller\PublicTripController;
use OCA\Tripbook\Controller\SyncController;
use OCA\Tripbook\Controller\TripController;
use OCA\Tripbook\Sync\ApplyResult;
use OCA\Tripbook\Sync\EntityType;
use OCA\Tripbook\Sync\PushService;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use PHPUnit\Framework\TestCase;

/**
 * Guards the machine-readable sync contract (openapi.json) and verifies that the JSON examples
 * in docs/sync-protocol.md stay valid against it.
 */
final class SyncContractTest extends TestCase {
	/** @var array<string, array<string, mixed>> */
	private array $schemas = [];

	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../openapi.json');
		$this->assertIsString($raw);
		/** @var array{components: array{schemas: array<string, array<string, mixed>>}} $spec */
		$spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		$this->schemas = $spec['components']['schemas'];
	}

	public function testSyncMutationSchemaMatchesPushContract(): void {
		$schema = $this->schemas['SyncMutation'] ?? null;
		$this->assertIsArray($schema);
		/** @var list<string> $required */
		$required = $schema['required'] ?? [];
		$this->assertContains('mutationId', $required);
		$this->assertContains('type', $required);
		$this->assertContains('id', $required);
		$this->assertContains('op', $required);
		$this->assertNotContains('baseVersion', $required, 'baseVersion is optional on push mutations');

		/** @var array<string, array<string, mixed>> $props */
		$props = $schema['properties'] ?? [];
		$this->assertTrue($props['baseVersion']['nullable'] ?? false);
		$this->assertSame(['upsert', 'delete'], $props['op']['enum'] ?? null);
		$this->assertEqualsCanonicalizing(
			array_map(static fn (EntityType $type): string => $type->value, EntityType::cases()),
			$props['type']['enum'] ?? [],
			'SyncMutation.type enum must cover every EntityType',
		);
		$this->assertSame(
			['$ref' => '#/components/schemas/SyncFieldValue'],
			$props['fields']['additionalProperties'] ?? null,
		);
	}

	public function testSyncMutationResultSchemaMatchesPushOutcomes(): void {
		$schema = $this->schemas['SyncMutationResult'] ?? null;
		$this->assertIsArray($schema);
		/** @var array<string, array<string, mixed>> $props */
		$props = $schema['properties'] ?? [];
		$this->assertSame(
			[ApplyResult::APPLIED, ApplyResult::CONFLICT, ApplyResult::REJECTED, PushService::STATUS_EXPIRED],
			$props['status']['enum'] ?? null,
		);
		$this->assertTrue($props['server']['nullable'] ?? false);
		/** @var list<array{'$ref'?: string}> $anyOf */
		$anyOf = $props['server']['anyOf'] ?? [];
		$refs = array_values(array_filter(array_map(static fn (array $item): ?string => $item['$ref'] ?? null, $anyOf)));
		foreach ([
			'#/components/schemas/SyncPlace',
			'#/components/schemas/SyncCollection',
			'#/components/schemas/SyncMembership',
			'#/components/schemas/SyncPhoto',
			'#/components/schemas/SyncCategory',
			'#/components/schemas/SyncTrip',
			'#/components/schemas/SyncStop',
			'#/components/schemas/SyncTripPhoto',
			'#/components/schemas/ChecklistItem',
			'#/components/schemas/ChecklistTemplate',
			'#/components/schemas/Booking',
			'#/components/schemas/Expense',
			'#/components/schemas/SyncValidationErrors',
		] as $expectedRef) {
			$this->assertContains($expectedRef, $refs);
		}
	}

	public function testSyncAndExpensiveTripEndpointsDeclareUserRateLimits(): void {
		$sync = new \ReflectionClass(SyncController::class);
		foreach (['pull', 'push'] as $method) {
			$attrs = $sync->getMethod($method)->getAttributes(UserRateLimit::class);
			$this->assertNotEmpty($attrs, 'SyncController::' . $method . ' must declare #[UserRateLimit]');
		}
		$trip = new \ReflectionClass(TripController::class);
		foreach (['importPhotos', 'refreshPhotos', 'nameStops', 'route', 'gpx', 'ics'] as $method) {
			$attrs = $trip->getMethod($method)->getAttributes(UserRateLimit::class);
			$this->assertNotEmpty($attrs, 'TripController::' . $method . ' must declare #[UserRateLimit]');
		}
		$immich = new \ReflectionClass(ImmichController::class);
		foreach (['saveCredentials', 'albums'] as $method) {
			$attrs = $immich->getMethod($method)->getAttributes(UserRateLimit::class);
			$this->assertNotEmpty($attrs, 'ImmichController::' . $method . ' must declare #[UserRateLimit]');
		}
		$place = new \ReflectionClass(PlaceController::class);
		foreach (['previewImport', 'import'] as $method) {
			$attrs = $place->getMethod($method)->getAttributes(UserRateLimit::class);
			$this->assertNotEmpty($attrs, 'PlaceController::' . $method . ' must declare #[UserRateLimit]');
		}
		$publicTrip = new \ReflectionClass(PublicTripController::class);
		foreach (['show', 'photoPreview', 'route', 'gpx'] as $method) {
			$attrs = $publicTrip->getMethod($method)->getAttributes(AnonRateLimit::class);
			$this->assertNotEmpty($attrs, 'PublicTripController::' . $method . ' must declare #[AnonRateLimit]');
		}
	}

	public function testSyncProtocolDocExamplesConformToOpenApiSchemas(): void {
		$doc = file_get_contents(__DIR__ . '/../../../docs/sync-protocol.md');
		$this->assertIsString($doc);

		// Extract fenced ```json blocks and validate the four core protocol examples against openapi.json.
		preg_match_all('/^[ \t]*```json\R(.*?)\R[ \t]*```/ms', $doc, $matches);
		$blocks = $matches[1];
		$validated = ['pull' => false, 'reset' => false, 'pushRequest' => false, 'pushResponse' => false];

		foreach ($blocks as $block) {
			if (str_contains($block, '...')) {
				continue;
			}
			$decoded = json_decode($block, true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($decoded)) {
				continue;
			}
			if (isset($decoded['changes'], $decoded['deleted'], $decoded['reset'])) {
				$this->assertMatchesSchema($decoded, $this->schemas['SyncPullPage'], 'SyncPullPage');
				if ($decoded['reset'] === true) {
					$validated['reset'] = true;
				} else {
					$validated['pull'] = true;
				}
			} elseif (isset($decoded['clientId'], $decoded['mutations']) && is_array($decoded['mutations'])) {
				$this->assertIsString($decoded['clientId']);
				foreach ($decoded['mutations'] as $i => $mutation) {
					$this->assertMatchesSchema($mutation, $this->schemas['SyncMutation'], 'SyncMutation[' . $i . ']');
				}
				$validated['pushRequest'] = true;
			} elseif (isset($decoded['results'], $decoded['lastMutationId'])) {
				$this->assertMatchesSchema($decoded, $this->schemas['SyncPushResponse'], 'SyncPushResponse');
				$validated['pushResponse'] = true;
			}
		}

		$this->assertTrue($validated['pull'], 'pull response example was not found/validated in docs/sync-protocol.md');
		$this->assertTrue($validated['reset'], 'reset response example was not found/validated in docs/sync-protocol.md');
		$this->assertTrue($validated['pushRequest'], 'push request example was not found/validated in docs/sync-protocol.md');
		$this->assertTrue($validated['pushResponse'], 'push response example was not found/validated in docs/sync-protocol.md');
	}

	/**
	 * Minimal OpenAPI 3.0 schema validator covering $ref, nullable, anyOf, enum, type, required,
	 * properties, additionalProperties, and items.
	 *
	 * @param array<string, mixed> $schema
	 */
	private function assertMatchesSchema(mixed $value, array $schema, string $path): void {
		$error = $this->validateSchema($value, $schema, $path);
		$this->assertNull($error, $error ?? '');
	}

	/**
	 * @param array<string, mixed> $schema
	 */
	private function validateSchema(mixed $value, array $schema, string $path): ?string {
		if (isset($schema['$ref']) && is_string($schema['$ref'])) {
			$name = str_replace('#/components/schemas/', '', $schema['$ref']);
			$target = $this->schemas[$name] ?? null;
			if (!is_array($target)) {
				return $path . ': unknown $ref ' . $schema['$ref'];
			}
			return $this->validateSchema($value, $target, $path);
		}

		if ($value === null) {
			return ($schema['nullable'] ?? false) === true ? null : $path . ': unexpected null';
		}

		if (isset($schema['anyOf']) && is_array($schema['anyOf'])) {
			$branchErrors = [];
			foreach ($schema['anyOf'] as $branch) {
				if (!is_array($branch)) {
					continue;
				}
				/** @var array<string, mixed> $branch */
				$err = $this->validateSchema($value, $branch, $path);
				if ($err === null) {
					return null;
				}
				$branchErrors[] = $err;
			}
			return $path . ': did not match anyOf (' . implode('; ', $branchErrors) . ')';
		}

		if (isset($schema['enum']) && is_array($schema['enum'])) {
			if (!in_array($value, $schema['enum'], true)) {
				return $path . ': value ' . json_encode($value) . ' not in enum';
			}
		}

		$type = $schema['type'] ?? null;
		if ($type === 'string') {
			return is_string($value) ? null : $path . ': expected string';
		}
		if ($type === 'integer') {
			return is_int($value) ? null : $path . ': expected integer';
		}
		if ($type === 'number') {
			return (is_int($value) || is_float($value)) ? null : $path . ': expected number';
		}
		if ($type === 'boolean') {
			return is_bool($value) ? null : $path . ': expected boolean';
		}
		if ($type === 'array') {
			if (!is_array($value) || !array_is_list($value)) {
				return $path . ': expected array';
			}
			if (isset($schema['items']) && is_array($schema['items'])) {
				/** @var array<string, mixed> $itemSchema */
				$itemSchema = $schema['items'];
				foreach ($value as $i => $item) {
					$err = $this->validateSchema($item, $itemSchema, $path . '[' . $i . ']');
					if ($err !== null) {
						return $err;
					}
				}
			}
			return null;
		}
		if ($type === 'object') {
			if (!is_array($value) || ($value !== [] && array_is_list($value))) {
				return $path . ': expected object';
			}
			/** @var list<string> $required */
			$required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
			foreach ($required as $req) {
				if (!array_key_exists($req, $value)) {
					return $path . ': missing required property ' . $req;
				}
			}
			/** @var array<string, array<string, mixed>> $properties */
			$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
			$additional = $schema['additionalProperties'] ?? null;
			foreach ($value as $prop => $propValue) {
				if (!is_string($prop)) {
					return $path . ': non-string key';
				}
				if (isset($properties[$prop])) {
					$err = $this->validateSchema($propValue, $properties[$prop], $path . '.' . $prop);
					if ($err !== null) {
						return $err;
					}
				} elseif (is_array($additional)) {
					/** @var array<string, mixed> $additional */
					$err = $this->validateSchema($propValue, $additional, $path . '.' . $prop);
					if ($err !== null) {
						return $err;
					}
				}
			}
			return null;
		}

		return null;
	}
}
