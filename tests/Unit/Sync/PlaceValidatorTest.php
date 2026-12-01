<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Sync;

use OCA\Tripbook\Db\Place;
use OCA\Tripbook\Exception\ValidationFailed;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlaceValidatorTest extends TestCase {
	private PlaceValidator $validator;

	protected function setUp(): void {
		$this->validator = new PlaceValidator();
	}

	/**
	 * @param array<string, mixed> $fields
	 * @return array<string, string>
	 */
	private function errors(array $fields, ?Place $current = null): array {
		try {
			$this->validator->validate($fields, $current);
		} catch (ValidationFailed $e) {
			return $e->errors;
		}
		$this->fail('Expected ValidationFailed');
	}

	private function existing(): Place {
		$place = new Place();
		$place->name = 'Existing';
		$place->category = 'general';
		$place->status = 'planned';
		$place->latitude = 10.0;
		$place->longitude = 20.0;
		return $place;
	}

	public function testValidCreateIsNormalized(): void {
		$fields = $this->validator->validate([
			'name' => '  A place  ',
			'latitude' => 40,
			'longitude' => -3.5,
			'tags' => [' rural ', 'spa'],
			'link' => 'https://example.org/x',
			'rating' => 5,
		], null);
		$this->assertSame('A place', $fields['name']);
		$this->assertSame(40.0, $fields['latitude']);
		$this->assertSame(-3.5, $fields['longitude']);
		$this->assertSame(['rural', 'spa'], $fields['tags']);
		$this->assertSame(5, $fields['rating']);
	}

	public function testDefaults(): void {
		$this->assertSame(['category' => 'general', 'status' => 'planned'], array_intersect_key(
			$this->validator->defaults(),
			['category' => true, 'status' => true],
		));
	}

	public function testNameRequiredOnCreate(): void {
		$this->assertArrayHasKey('name', $this->errors(['description' => 'x']));
	}

	public function testNameNotRequiredOnUpdate(): void {
		$this->assertSame(['rating' => 3], $this->validator->validate(['rating' => 3], $this->existing()));
	}

	/** @return array<string, array{mixed}> */
	public static function badNames(): array {
		return [
			'blank after trim' => ['   '],
			'too long' => [str_repeat('a', 256)],
			'null' => [null],
			'not a string' => [12],
		];
	}

	#[DataProvider('badNames')]
	public function testNameLength(mixed $name): void {
		$this->assertArrayHasKey('name', $this->errors(['name' => $name]));
	}

	public function testNameMaxLengthIsAccepted(): void {
		$name = str_repeat('é', 255);
		$this->assertSame($name, $this->validator->validate(['name' => $name], null)['name']);
	}

	/** @return array<string, array{string, mixed}> */
	public static function badCoordinates(): array {
		return [
			'latitude above 90' => ['latitude', 90.0001],
			'latitude below -90' => ['latitude', -91],
			'longitude above 180' => ['longitude', 180.5],
			'longitude below -180' => ['longitude', -181],
			'latitude not a number' => ['latitude', '40'],
			'latitude not finite' => ['latitude', NAN],
		];
	}

	#[DataProvider('badCoordinates')]
	public function testCoordinateRanges(string $field, mixed $value): void {
		$fields = ['name' => 'x', 'latitude' => 1.0, 'longitude' => 1.0];
		$fields[$field] = $value;
		$this->assertArrayHasKey($field, $this->errors($fields));
	}

	public function testCoordinateBoundsAreAccepted(): void {
		$fields = $this->validator->validate(['name' => 'x', 'latitude' => -90, 'longitude' => 180], null);
		$this->assertSame(-90.0, $fields['latitude']);
		$this->assertSame(180.0, $fields['longitude']);
	}

	public function testCoordinatesAreRoundedToSevenDecimals(): void {
		$fields = $this->validator->validate(['name' => 'x', 'latitude' => 40.123456789, 'longitude' => -3.00000004], null);
		$this->assertSame(40.1234568, $fields['latitude']);
		$this->assertSame(-3.0, $fields['longitude']);
		// Sending the stored value again gives exactly the stored value: no change, no conflict.
		$this->assertSame(40.1234568, $this->validator->validate(['latitude' => 40.1234568], $this->existing())['latitude']);
	}

	public function testCoordinatesBothOrNeither(): void {
		$this->assertArrayHasKey('longitude', $this->errors(['name' => 'x', 'latitude' => 1.0]));
		$this->assertArrayHasKey('latitude', $this->errors(['name' => 'x', 'longitude' => 1.0]));
		$this->assertArrayHasKey('longitude', $this->errors(['name' => 'x', 'latitude' => 1.0, 'longitude' => null]));
		$this->assertSame(['latitude' => null, 'longitude' => null], $this->validator->validate(['latitude' => null, 'longitude' => null], $this->existing()));
	}

	public function testCoordinatesBothOrNeitherAgainstCurrentRow(): void {
		// The current row has both: changing one is fine, clearing one is not.
		$this->assertSame(['latitude' => 11.0], $this->validator->validate(['latitude' => 11.0], $this->existing()));
		$this->assertArrayHasKey('longitude', $this->errors(['latitude' => null], $this->existing()));
	}

	public function testCategory(): void {
		foreach (['general', 'place', 'hotel', 'tour', 'route'] as $category) {
			$this->assertSame($category, $this->validator->validate(['name' => 'x', 'category' => $category], null)['category']);
		}
		$this->assertArrayHasKey('category', $this->errors(['name' => 'x', 'category' => 'places']));
		$this->assertArrayHasKey('category', $this->errors(['name' => 'x', 'category' => null]));
	}

	public function testCategoryMayBeTheIdOfACustomCategory(): void {
		// Whose category it is needs the database: PlaceGuard checks it.
		$id = '019a7c1e-6000-7000-8000-000000000001';
		$this->assertSame($id, $this->validator->validate(['name' => 'x', 'category' => $id], null)['category']);
		$this->assertArrayHasKey('category', $this->errors(['name' => 'x', 'category' => strtoupper($id)]));
		$this->assertArrayHasKey('category', $this->errors(['name' => 'x', 'category' => '019a7c1e-6000-4000-8000-000000000001']));
	}

	public function testStatus(): void {
		foreach (['planned', 'visited'] as $status) {
			$this->assertSame($status, $this->validator->validate(['name' => 'x', 'status' => $status], null)['status']);
		}
		$this->assertArrayHasKey('status', $this->errors(['name' => 'x', 'status' => 'done']));
		$this->assertArrayHasKey('status', $this->errors(['name' => 'x', 'status' => null]));
	}

	public function testRating(): void {
		$this->assertNull($this->validator->validate(['name' => 'x', 'rating' => null], null)['rating']);
		$this->assertSame(1, $this->validator->validate(['name' => 'x', 'rating' => 1], null)['rating']);
		foreach ([0, 6, 4.5, '3'] as $bad) {
			$this->assertArrayHasKey('rating', $this->errors(['name' => 'x', 'rating' => $bad]));
		}
	}

	public function testUrls(): void {
		foreach (['link', 'sourceUrl'] as $field) {
			$this->assertNull($this->validator->validate(['name' => 'x', $field => null], null)[$field]);
			$this->assertSame('http://example.org', $this->validator->validate(['name' => 'x', $field => 'http://example.org'], null)[$field]);
			$long = 'https://example.org/' . str_repeat('a', 2048 - 20);
			$this->assertSame($long, $this->validator->validate(['name' => 'x', $field => $long], null)[$field]);
			foreach (['ftp://example.org', 'javascript:alert(1)', 'not a url', '', $long . 'a', 5] as $bad) {
				$this->assertArrayHasKey($field, $this->errors(['name' => 'x', $field => $bad]), var_export($bad, true));
			}
		}
	}

	/** @return array<string, array{string}> */
	public static function unicodeUrls(): array {
		return [
			'UTF-8 path' => ['https://es.wikipedia.org/wiki/Peñíscola'],
			'UTF-8 query and fragment' => ['https://example.org/search?q=café&lang=fr#été'],
			'IDN host' => ['https://münchen.example/stadt'],
			'punycode host' => ['https://xn--mnchen-3ya.example/'],
			'port and percent-encoding' => ['http://example.org:8080/a%20b?x=1'],
			'IPv6 host' => ['http://[2001:db8::1]/'],
		];
	}

	#[DataProvider('unicodeUrls')]
	public function testUnicodeUrlsAreAcceptedAndStoredAsSent(string $url): void {
		$this->assertSame($url, $this->validator->validate(['name' => 'x', 'link' => $url], null)['link']);
	}

	/** @return array<string, array{string}> */
	public static function badUrls(): array {
		return [
			'javascript' => ['javascript:alert(1)'],
			'data' => ['data:text/html,hi'],
			'missing host' => ['https:///path'],
			'scheme only' => ['https://'],
			'no slashes' => ['http:example.org'],
			'relative' => ['//example.org/x'],
			'space in path' => ['https://example.org/a b'],
			'space in host' => ['https://exa mple.org/'],
			'leading space' => [' https://example.org/'],
			'newline' => ["https://example.org/\nx"],
			'tab' => ["https://example.org/\tx"],
			'no-break space' => ["https://example.org/a\u{00A0}b"],
			'control character' => ["https://example.org/\x01"],
			'invalid UTF-8' => ["https://example.org/\xC3"],
			'backslash in host' => ['https://evil.example\\@good.example/'],
			'too many bytes' => ['https://example.org/' . str_repeat('ñ', 1015)],
		];
	}

	#[DataProvider('badUrls')]
	public function testBadUrlsAreRejected(string $url): void {
		$this->assertArrayHasKey('sourceUrl', $this->errors(['name' => 'x', 'sourceUrl' => $url]));
	}

	public function testTagsMustBeListOfStrings(): void {
		$this->assertSame([], $this->validator->validate(['name' => 'x', 'tags' => []], null)['tags']);
		foreach ([null, 'rural', ['a' => 'rural'], [1], [['x']]] as $bad) {
			$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => $bad]));
		}
	}

	public function testTagLength(): void {
		$this->assertSame([str_repeat('t', 64)], $this->validator->validate(['name' => 'x', 'tags' => [str_repeat('t', 64)]], null)['tags']);
		$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => ['  ']]));
		$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => [str_repeat('t', 65)]]));
	}

	public function testTagsCaseInsensitiveDuplicates(): void {
		$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => ['Spa', ' spa']]));
		$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => ['ÁRBOL', 'árbol']]));
	}

	public function testAtMostFiftyTags(): void {
		$fifty = array_map(static fn (int $i): string => 'tag' . $i, range(1, 50));
		$this->assertSame($fifty, $this->validator->validate(['name' => 'x', 'tags' => $fifty], null)['tags']);
		$this->assertArrayHasKey('tags', $this->errors(['name' => 'x', 'tags' => [...$fifty, 'tag51']]));
	}

	/** Shape only; that the photo is a live photo of the place is checked by PlaceGuard. */
	public function testCoverPhotoIdIsNullOrPhotoId(): void {
		$this->assertNull($this->validator->validate(['name' => 'x', 'coverPhotoId' => null], null)['coverPhotoId']);
		$id = '01890a5d-ac96-774b-bcce-b302099a8057';
		$this->assertSame($id, $this->validator->validate(['name' => 'x', 'coverPhotoId' => $id], null)['coverPhotoId']);
		$this->assertArrayHasKey('coverPhotoId', $this->errors(['name' => 'x', 'coverPhotoId' => strtoupper($id)]));
		$this->assertArrayHasKey('coverPhotoId', $this->errors(['name' => 'x', 'coverPhotoId' => 5]));
	}

	public function testDescriptionAndLocationText(): void {
		$fields = $this->validator->validate(['name' => 'x', 'description' => "# Markdown\n", 'locationText' => null], null);
		$this->assertSame("# Markdown\n", $fields['description']);
		$this->assertNull($fields['locationText']);
		$this->assertArrayHasKey('description', $this->errors(['name' => 'x', 'description' => 3]));
		$longest = str_repeat('é', 100_000);
		$this->assertSame($longest, $this->validator->validate(['name' => 'x', 'description' => $longest], null)['description']);
		$this->assertArrayHasKey('description', $this->errors(['name' => 'x', 'description' => $longest . 'a']));
		$this->assertArrayHasKey('locationText', $this->errors(['name' => 'x', 'locationText' => str_repeat('a', 256)]));
	}

	public function testUnknownFieldsAreRejected(): void {
		$errors = $this->errors(['name' => 'x', 'userId' => 'someone', 'colour' => 'red']);
		$this->assertArrayHasKey('userId', $errors);
		$this->assertArrayHasKey('colour', $errors);
	}

	public function testCollectsAllErrors(): void {
		$errors = $this->errors(['rating' => 9, 'status' => 'nope']);
		$this->assertEqualsCanonicalizing(['name', 'rating', 'status'], array_keys($errors));
	}

	public function testValidFieldsKeepsOnlyTheValidOnes(): void {
		$this->assertSame(
			['category' => 'hotel', 'latitude' => 40.1234568, 'link' => null],
			$this->validator->validFields(['category' => 'hotel', 'status' => 'nope', 'latitude' => 40.12345678, 'link' => null, 'tags' => 'x', 'unknown' => 1]),
		);
	}

	public function testValidFieldsKeepsOnlyBuiltInCategories(): void {
		$this->assertSame([], $this->validator->validFields(['category' => '019a7c1e-6000-7000-8000-000000000001']));
	}
}
