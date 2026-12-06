<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Controller;

use OCA\Tripbook\BackgroundJob\RecalculateTravel;
use OCA\Tripbook\Sync\PullService;
use OCP\BackgroundJob\IJobList;
use OCP\Server;

final class SettingsControllerTest extends OcsHttpTestCase {
	public function testDefaultsWithoutAnyWrite(): void {
		$response = $this->request('GET', '/settings');
		$this->assertSame(200, $response['status']);
		$this->assertSame(['home' => null, 'photoFolder' => 'Tripbook', 'matchRadiusM' => 300, 'version' => 0], $response['data']);
	}

	public function testSettingsChangeBumpsSettingsVersion(): void {
		$place = $this->request('POST', '/places', ['name' => 'Lago']);
		$this->assertSame(201, $place['status']);

		$first = $this->request('PUT', '/settings', ['home' => ['lat' => 40.4, 'lon' => -3.7, 'label' => 'Home']]);
		$this->assertSame(200, $first['status'], json_encode($first['data']));
		$this->assertSame(['lat' => 40.4, 'lon' => -3.7, 'label' => 'Home'], $first['data']['home']);
		$this->assertSame('Tripbook', $first['data']['photoFolder']);
		$this->assertGreaterThan($place['data']['version'], $first['data']['version'], 'settings use the shared version clock');
		$this->assertSame($first['data'], $this->request('GET', '/settings')['data']);

		// The change reaches clients through pull.
		$page = Server::get(PullService::class)->pull($this->userId, (int)$place['data']['version']);
		$this->assertSame($first['data'], $page['changes']['settings']);

		$second = $this->request('PUT', '/settings', ['photoFolder' => 'Trips/Photos']);
		$this->assertSame(200, $second['status']);
		$this->assertSame('Trips/Photos', $second['data']['photoFolder']);
		$this->assertSame($first['data']['home'], $second['data']['home'], 'absent keys are untouched');
		$this->assertGreaterThan($first['data']['version'], $second['data']['version']);

		$same = $this->request('PUT', '/settings', ['photoFolder' => 'Trips/Photos', 'home' => ['lat' => 40.4, 'lon' => -3.7, 'label' => 'Home']]);
		$this->assertSame($second['data'], $same['data'], 'no change, no new version');

		$cleared = $this->request('PUT', '/settings', ['home' => null]);
		$this->assertNull($cleared['data']['home']);
		$this->assertGreaterThan($second['data']['version'], $cleared['data']['version']);

		$next = $this->request('POST', '/places', ['name' => 'Otro']);
		$this->assertGreaterThan($cleared['data']['version'], $next['data']['version'], 'the clock keeps growing');
	}

	public function testTheRadiusToMatchStopsIsThreeHundredMetresUntilChanged(): void {
		$this->assertSame(300, $this->request('GET', '/settings')['data']['matchRadiusM']);

		$changed = $this->request('PUT', '/settings', ['matchRadiusM' => 500]);
		$this->assertSame(200, $changed['status'], json_encode($changed['data']));
		$this->assertSame(500, $changed['data']['matchRadiusM']);
		$this->assertGreaterThan(0, $changed['data']['version']);

		$same = $this->request('PUT', '/settings', ['matchRadiusM' => 500]);
		$this->assertSame($changed['data'], $same['data'], 'no change, no new version');
	}

	public function testOnlyAnotherPositionOfTheHomeHasTheDrivesComputedAgain(): void {
		$jobs = Server::get(IJobList::class);
		$job = ['userId' => $this->userId];
		$this->request('PUT', '/settings', ['home' => ['lat' => 40.4, 'lon' => -3.7, 'label' => 'Home']]);
		$this->assertTrue($jobs->has(RecalculateTravel::class, $job));
		$jobs->remove(RecalculateTravel::class, $job);

		$renamed = $this->request('PUT', '/settings', ['home' => ['lat' => 40.4, 'lon' => -3.7, 'label' => 'Flat']]);
		$this->assertSame('Flat', $renamed['data']['home']['label']);
		$this->assertFalse($jobs->has(RecalculateTravel::class, $job), 'a label changes no drive');

		$this->request('PUT', '/settings', ['home' => ['lat' => 41.4, 'lon' => -3.7, 'label' => 'Flat']]);
		$this->assertTrue($jobs->has(RecalculateTravel::class, $job));
		$jobs->remove(RecalculateTravel::class, $job);
	}

	public function testHomeIsRoundedToSevenDecimals(): void {
		$first = $this->request('PUT', '/settings', ['home' => ['lat' => 40.123456789, 'lon' => -3.987654321]]);
		$this->assertSame(200, $first['status']);
		$this->assertSame(['lat' => 40.1234568, 'lon' => -3.9876543, 'label' => null], $first['data']['home']);

		// The same point again, at any precision that rounds to it, changes nothing.
		$again = $this->request('PUT', '/settings', ['home' => ['lat' => 40.12345678, 'lon' => -3.98765431]]);
		$this->assertSame($first['data'], $again['data']);
	}

	public function testSettingsAreIsolatedPerUser(): void {
		$this->request('PUT', '/settings', ['photoFolder' => 'Mine']);
		$this->assertSame('Tripbook', $this->request('GET', '/settings', null, [], $this->otherUserId)['data']['photoFolder']);
	}

	/** @return array<string, array{array<string, mixed>, string}> */
	public static function invalidBodies(): array {
		return [
			'lat too high' => [['home' => ['lat' => 91, 'lon' => 0]], 'home.lat'],
			'lon too low' => [['home' => ['lat' => 0, 'lon' => -181]], 'home.lon'],
			'lat missing' => [['home' => ['lon' => 0]], 'home.lat'],
			'lat string' => [['home' => ['lat' => '1', 'lon' => 0]], 'home.lat'],
			'label too long' => [['home' => ['lat' => 0, 'lon' => 0, 'label' => str_repeat('a', 256)]], 'home.label'],
			'label not string' => [['home' => ['lat' => 0, 'lon' => 0, 'label' => 5]], 'home.label'],
			'home not object' => [['home' => 'here'], 'home'],
			'home unknown key' => [['home' => ['lat' => 0, 'lon' => 0, 'zoom' => 3]], 'home.zoom'],
			'folder absolute' => [['photoFolder' => '/Tripbook'], 'photoFolder'],
			'folder parent' => [['photoFolder' => 'a/../b'], 'photoFolder'],
			'folder dotdot' => [['photoFolder' => '..'], 'photoFolder'],
			'folder empty' => [['photoFolder' => ''], 'photoFolder'],
			'folder empty segment' => [['photoFolder' => 'a//b'], 'photoFolder'],
			'folder trailing slash' => [['photoFolder' => 'a/'], 'photoFolder'],
			'folder too long' => [['photoFolder' => str_repeat('a', 256)], 'photoFolder'],
			'folder not string' => [['photoFolder' => 3], 'photoFolder'],
			'radius too small' => [['matchRadiusM' => 49], 'matchRadiusM'],
			'radius too large' => [['matchRadiusM' => 5001], 'matchRadiusM'],
			'radius not an integer' => [['matchRadiusM' => 300.5], 'matchRadiusM'],
			'radius as text' => [['matchRadiusM' => '300'], 'matchRadiusM'],
			'unknown key' => [['theme' => 'dark'], 'theme'],
		];
	}

	/**
	 * @param array<string, mixed> $body
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('invalidBodies')]
	public function testInvalidSettingsAre400AndChangeNothing(array $body, string $field): void {
		$response = $this->request('PUT', '/settings', $body);
		$this->assertSame(400, $response['status']);
		$this->assertArrayHasKey($field, $response['data']['errors']);
		$this->assertSame(0, $this->request('GET', '/settings')['data']['version']);
	}

	public function testBoundaryValuesAreAccepted(): void {
		$response = $this->request('PUT', '/settings', ['home' => ['lat' => -90, 'lon' => 180, 'label' => str_repeat('a', 255)], 'photoFolder' => str_repeat('a', 255)]);
		$this->assertSame(200, $response['status'], json_encode($response['data']));
		$this->assertEquals(-90, $response['data']['home']['lat']);
	}
}
