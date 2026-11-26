<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes;

/**
 * API shapes for psalm and the OpenAPI extractor (aliases must start with "Viajes").
 *
 * Rows are Sync\Serializer output: every column by its camelCase name, dates as ISO 8601
 * UTC ("2026-11-25T10:00:00+00:00").
 *
 * @psalm-type ViajesSyncPlace = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     description: ?string,
 *     latitude: ?float,
 *     longitude: ?float,
 *     locationText: ?string,
 *     category: string,
 *     status: string,
 *     rating: ?int,
 *     link: ?string,
 *     sourceUrl: ?string,
 *     tags: list<string>,
 *     coverPhotoId: ?string,
 * }
 *
 * @psalm-type ViajesSyncCollection = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     name: string,
 *     description: ?string,
 * }
 *
 * @psalm-type ViajesSyncMembership = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     placeId: string,
 *     collectionId: string,
 * }
 *
 * @psalm-type ViajesSyncPhoto = array{
 *     id: string,
 *     version: int,
 *     deleted: bool,
 *     createdAt: string,
 *     updatedAt: string,
 *     placeId: string,
 *     position: int,
 *     caption: ?string,
 *     fileId: ?int,
 *     mime: ?string,
 * }
 *
 * @psalm-type ViajesSyncTravel = array{
 *     placeId: string,
 *     durationS: ?int,
 *     distanceM: ?int,
 *     status: string,
 *     version: int,
 * }
 *
 * @psalm-type ViajesSyncSettings = array{
 *     home: ?array{lat: float, lon: float, label: ?string},
 *     photoFolder: string,
 *     version: int,
 * }
 *
 * @psalm-type ViajesSyncPullPage = array{
 *     cursor: int,
 *     hasMore: bool,
 *     reset: bool,
 *     changes: array{
 *         places: list<ViajesSyncPlace>,
 *         collections: list<ViajesSyncCollection>,
 *         memberships: list<ViajesSyncMembership>,
 *         photos: list<ViajesSyncPhoto>,
 *         travel: list<ViajesSyncTravel>,
 *         settings: ?ViajesSyncSettings,
 *     },
 *     deleted: array{
 *         places: list<string>,
 *         collections: list<string>,
 *         memberships: list<string>,
 *         photos: list<string>,
 *     },
 * }
 *
 * @psalm-type ViajesSyncMutation = array{
 *     mutationId: int,
 *     type: string,
 *     id: string,
 *     op: string,
 *     baseVersion: ?int,
 *     fields?: array<string, mixed>,
 * }
 *
 * @psalm-type ViajesSyncMutationResult = array{
 *     mutationId: int,
 *     status: string,
 *     version: ?int,
 *     reason: ?string,
 *     conflictFields: list<string>,
 *     server: ?array<string, mixed>,
 *     replayed: bool,
 * }
 *
 * @psalm-type ViajesSyncPushResponse = array{
 *     results: list<ViajesSyncMutationResult>,
 *     lastMutationId: int,
 * }
 *
 * @psalm-type ViajesDeleted = array{
 *     id: string,
 *     version: int,
 * }
 *
 * @psalm-type ViajesGeocodeResult = array{
 *     lat: float,
 *     lon: float,
 *     label: string,
 * }
 *
 * @psalm-type ViajesError = array{
 *     message: string,
 *     errors: array<string, string>,
 * }
 *
 * @psalm-suppress UnusedClass only holds type aliases
 */
final class ResponseDefinitions {
}
