<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

final class TagRewriteTest extends OcsHttpTestCase {
	/**
	 * @param list<string> $tags
	 * @param ?string $as user to act as, the test user by default
	 * @return string the id of the created place
	 */
	private function createPlace(string $name, array $tags, ?string $as = null): string {
		$response = $this->request('POST', '/places', ['name' => $name, 'tags' => $tags], [], $as);
		$this->assertSame(201, $response['status'], json_encode($response['data']));
		/** @var string $id */
		$id = $response['data']['id'];
		return $id;
	}

	/** @return array<string, mixed> */
	private function place(string $id): array {
		/** @var array<string, mixed> */
		return $this->request('GET', '/places/' . $id)['data'];
	}

	public function testRenameChangesEveryPlaceIgnoringCase(): void {
		$a = $this->createPlace('A', ['lake', 'Forest']);
		$b = $this->createPlace('B', ['forest']);
		$c = $this->createPlace('C', ['lake']);

		$response = $this->request('POST', '/tags/rename', ['tag' => 'FOREST', 'name' => ' woods ']);

		$this->assertSame(200, $response['status']);
		$this->assertSame(['places' => 2], $response['data']);
		$this->assertSame(['lake', 'woods'], $this->place($a)['tags']);
		$this->assertSame(['woods'], $this->place($b)['tags']);
		$this->assertSame(['lake'], $this->place($c)['tags']);
	}

	public function testRenameToAnExistingTagMergesThem(): void {
		$both = $this->createPlace('Both', ['pueblo bonito', 'rural', 'pueblo-bonito']);
		$one = $this->createPlace('One', ['pueblo bonito']);

		$this->request('POST', '/tags/rename', ['tag' => 'pueblo bonito', 'name' => 'pueblo-bonito']);

		$this->assertSame(['pueblo-bonito', 'rural'], $this->place($both)['tags']);
		$this->assertSame(['pueblo-bonito'], $this->place($one)['tags']);
		$this->assertSame([['tag' => 'pueblo-bonito', 'count' => 2], ['tag' => 'rural', 'count' => 1]], $this->request('GET', '/tags')['data']);
	}

	public function testRenameCanChangeOnlyTheCase(): void {
		$a = $this->createPlace('A', ['EscapadaRural']);
		$b = $this->createPlace('B', ['escapadarural']);

		$response = $this->request('POST', '/tags/rename', ['tag' => 'escapadarural', 'name' => 'escapada rural']);

		$this->assertSame(['places' => 2], $response['data']);
		$this->assertSame(['escapada rural'], $this->place($a)['tags']);
		$this->assertSame(['escapada rural'], $this->place($b)['tags']);
	}

	public function testChangedPlacesGetOneNewVersion(): void {
		$a = $this->createPlace('A', ['old']);
		$b = $this->createPlace('B', ['old']);
		$untouched = $this->createPlace('C', ['other']);
		$before = $this->place($untouched)['version'];

		$this->request('POST', '/tags/rename', ['tag' => 'old', 'name' => 'new']);

		$version = $this->place($a)['version'];
		$this->assertSame($version, $this->place($b)['version']);
		$this->assertGreaterThan($before, $version);
		$this->assertSame($before, $this->place($untouched)['version']);
	}

	public function testRenameRejectsAnInvalidName(): void {
		$a = $this->createPlace('A', ['lake']);

		$blank = $this->request('POST', '/tags/rename', ['tag' => 'lake', 'name' => '  ']);
		$long = $this->request('POST', '/tags/rename', ['tag' => 'lake', 'name' => str_repeat('x', 65)]);

		$this->assertSame(400, $blank['status']);
		$this->assertArrayHasKey('name', $blank['data']['errors']);
		$this->assertSame(400, $long['status']);
		$this->assertSame(['lake'], $this->place($a)['tags']);
	}

	public function testRemoveDropsTheTagFromEveryPlace(): void {
		$a = $this->createPlace('A', ['lake', 'Spa']);
		$b = $this->createPlace('B', ['spa']);

		$response = $this->request('POST', '/tags/remove', ['tag' => 'SPA']);

		$this->assertSame(['places' => 2], $response['data']);
		$this->assertSame(['lake'], $this->place($a)['tags']);
		$this->assertSame([], $this->place($b)['tags']);
	}

	public function testTagsWithSlashesWork(): void {
		$a = $this->createPlace('A', ['a/b']);

		$this->request('POST', '/tags/rename', ['tag' => 'a/b', 'name' => 'c/d']);

		$this->assertSame(['c/d'], $this->place($a)['tags']);
	}

	public function testAnUnknownTagChangesNothing(): void {
		$this->assertSame(['places' => 0], $this->request('POST', '/tags/remove', ['tag' => 'nowhere'])['data']);
	}

	public function testOtherUsersAndDeletedPlacesAreLeftAlone(): void {
		$theirs = $this->createPlace('Theirs', ['lake'], $this->otherUserId);
		$gone = $this->createPlace('Gone', ['lake']);
		$this->request('DELETE', '/places/' . $gone);
		$mine = $this->createPlace('Mine', ['lake']);

		$response = $this->request('POST', '/tags/remove', ['tag' => 'lake']);

		$this->assertSame(['places' => 1], $response['data']);
		$this->assertSame([], $this->place($mine)['tags']);
		$this->assertSame(['lake'], $this->request('GET', '/places/' . $theirs, null, [], $this->otherUserId)['data']['tags']);
	}
}
