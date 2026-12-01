<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\BackgroundJob\RunAutofill;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Tests\Integration\Controller\OcsHttpTestCase;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Server;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The autofill from the HTTP request to the finished draft, with nothing mocked: POST over HTTP,
 * the queued RunAutofill job taken from the real job list and started (in this process, or by
 * `occ background-job:execute`), and GET over HTTP.
 *
 * Nominatim is a local stub server whose answer the first word of the search picks (see
 * tests/fixtures/autofill/nominatim-router.php). Wikipedia, Wikidata and Commons cannot be
 * redirected to a stub, so the instance's HTTP proxy points to a closed port for the whole class:
 * they are unreachable, like in an offline instance. The draft then comes from OpenStreetMap
 * alone. No text generation provider is installed either, so the AI step is skipped; the AI
 * branch needs Wikipedia facts and is covered with mocks in AutofillFlowTest.
 *
 * Whatever an upstream does, the request must end as done or failed, never stay running.
 */
final class AutofillJobTest extends OcsHttpTestCase {
	use AssertsJsonObjects;

	/** Nothing listens here: the connection is refused at once. */
	private const string UNREACHABLE_PROXY = '127.0.0.1:1';
	/** Hosts the proxy is not used for: the stub. */
	private const array PROXY_EXCLUDE = ['127.0.0.1'];

	private static ?NominatimStub $nominatim = null;
	/** @var array<string, mixed> system values this class changed, with their original (null: unset) */
	private static array $originalSystemValues = [];
	/** @var string|null the Nominatim URL setting before this class changed it (null: unset) */
	private static ?string $originalNominatimUrl = null;
	private static bool $nominatimUrlChanged = false;

	/** @var list<string> */
	private array $requestIds = [];
	private string $searchSuffix = '';

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->searchSuffix = bin2hex(random_bytes(4));
	}

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		try {
			self::$nominatim = NominatimStub::start();
			self::overrideNominatimUrl(self::$nominatim->url);
			self::overrideSystemValue('proxy', self::UNREACHABLE_PROXY);
			self::overrideSystemValue('proxyexclude', self::PROXY_EXCLUDE);
		} catch (\Throwable $e) {
			self::restore();
			throw $e;
		}
	}

	public static function tearDownAfterClass(): void {
		self::restore();
	}

	private static function overrideNominatimUrl(string $url): void {
		$appConfig = Server::get(IAppConfig::class);
		self::$originalNominatimUrl = $appConfig->hasKey(Application::APP_ID, ConfigLexicon::NOMINATIM_URL)
			? $appConfig->getValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL)
			: null;
		self::$nominatimUrlChanged = true;
		$appConfig->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, $url);
	}

	/** @param string|list<string> $value */
	private static function overrideSystemValue(string $key, string|array $value): void {
		$config = Server::get(IConfig::class);
		/** @var mixed $original */
		$original = $config->getSystemValue($key, null);
		self::$originalSystemValues[$key] = $original;
		$config->setSystemValue($key, $value);
	}

	/** Undoes whatever setUpBeforeClass() got to do, also when it failed halfway. */
	private static function restore(): void {
		$config = Server::get(IConfig::class);
		foreach (self::$originalSystemValues as $key => $original) {
			if ($original === null) {
				$config->deleteSystemValue($key);
			} else {
				$config->setSystemValue($key, $original);
			}
		}
		self::$originalSystemValues = [];

		if (self::$nominatimUrlChanged) {
			$appConfig = Server::get(IAppConfig::class);
			if (self::$originalNominatimUrl === null) {
				$appConfig->deleteKey(Application::APP_ID, ConfigLexicon::NOMINATIM_URL);
			} else {
				$appConfig->setValueString(Application::APP_ID, ConfigLexicon::NOMINATIM_URL, self::$originalNominatimUrl);
			}
			self::$nominatimUrlChanged = false;
		}
		self::$nominatim?->stop();
		self::$nominatim = null;
		parent::tearDownAfterClass();
	}

	#[\Override]
	protected function tearDown(): void {
		$jobs = Server::get(IJobList::class);
		foreach ($this->queuedJobs() as $job) {
			$jobs->remove($job);
		}
		if ($this->requestIds !== []) {
			$qb = Server::get(IDBConnection::class)->getQueryBuilder();
			$qb->delete(AutofillRequestRepository::TABLE)
				->where($qb->expr()->in('id', $qb->createNamedParameter($this->requestIds, IQueryBuilder::PARAM_STR_ARRAY)))
				->executeStatement();
		}
		parent::tearDown();
	}

	public function testDraftIsDoneWithTheOpenStreetMapFields(): void {
		$id = $this->start('ok');

		$this->assertSame(['status' => 'running', 'draft' => null, 'sources' => []], $this->poll($id), 'nothing happens before the job runs');
		$this->runJob($id);
		$result = $this->poll($id);

		$this->assertSame('done', $result['status']);
		$this->assertNotNull($result['draft']);
		$this->assertSame('Eiffel Tower', $result['draft']['name']);
		$this->assertSame(48.8582599, $result['draft']['latitude']);
		$this->assertSame(2.2945006, $result['draft']['longitude']);
		$this->assertSame('Eiffel Tower, Paris, France', $result['draft']['locationText']);
		self::assertSameObject(
			['name' => 'osm', 'latitude' => 'osm', 'longitude' => 'osm', 'locationText' => 'osm'],
			$result['draft']['fieldSources'],
			'nothing came from Wikipedia, which is unreachable',
		);
		self::assertSameObject(
			[['kind' => 'osm', 'url' => 'https://www.openstreetmap.org/?mlat=48.8582599&mlon=2.2945006#map=17/48.8582599/2.2945006']],
			$result['sources'],
		);
	}

	public function testDraftIsDoneWhenTheJobRunsInTheJobWorkerProcess(): void {
		$id = $this->start('ok');
		$job = $this->queuedJob($id);

		$output = [];
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(\nextcloudRoot() . '/occ') . ' background-job:execute --force-execute ' . (int)$job->getId() . ' 2>&1', $output, $exitCode);

		$this->assertSame(0, $exitCode, implode("\n", $output));
		$this->assertSame('done', $this->poll($id)['status']);
		$this->assertSame([], $this->queuedJobs(), 'the job removed itself from the list');
	}

	/** @return array<string, array{string}> */
	public static function failingNominatim(): array {
		return [
			'server error' => ['down'],
			'not JSON' => ['garbage'],
			'no match' => ['empty'],
			'only an impossible position' => ['badcoords'],
		];
	}

	#[DataProvider('failingNominatim')]
	public function testFailingGeocoderWithoutWikipediaEndsFailed(string $behaviour): void {
		$id = $this->start($behaviour);

		$this->runJob($id);

		$this->assertSame(['status' => 'failed', 'draft' => null, 'sources' => []], $this->poll($id));
	}

	public function testFinishedDraftIsReusedWithoutAnotherJob(): void {
		$id = $this->start('ok');
		$this->runJob($id);

		$this->assertSame($id, $this->start('ok'));
		$this->assertSame([], $this->queuedJobs());
	}

	public function testFailedDraftIsAttemptedAgain(): void {
		$first = $this->start('down');
		$this->runJob($first);

		$second = $this->start('down');

		$this->assertNotSame($first, $second);
		$this->assertSame('running', $this->poll($second)['status']);
	}

	/**
	 * POSTs a search that the stub answers as $behaviour (its first word). Unique per test, so that
	 * the geocoding cache and the drafts of earlier tests do not answer it.
	 */
	private function start(string $behaviour): string {
		$response = $this->request('POST', '/autofill', ['query' => $behaviour . ' eiffel tower ' . $this->searchSuffix, 'lang' => 'en']);
		$this->assertSame(202, $response['status'], $response['body']);
		/** @var array{id: string} $data */
		$data = $response['data'];
		$this->requestIds[] = $data['id'];
		return $data['id'];
	}

	/** @return array{status: string, draft: ?array<string, mixed>, sources: list<array{kind: string, url: ?string}>} */
	private function poll(string $id): array {
		$response = $this->request('GET', '/autofill/' . $id);
		$this->assertSame(200, $response['status'], $response['body']);
		/** @var array{status: string, draft: ?array<string, mixed>, sources: list<array{kind: string, url: ?string}>} */
		return $response['data'];
	}

	/** Starts the queued job the way the job list does. */
	private function runJob(string $id): void {
		$job = $this->queuedJob($id);
		$job->start(Server::get(IJobList::class));
		$this->assertNotContains($id, array_map(static fn (IJob $queued): string => self::requestIdOf($queued), $this->queuedJobs()), 'a queued job is removed when it starts');
	}

	private function queuedJob(string $requestId): IJob {
		foreach ($this->queuedJobs() as $job) {
			if (self::requestIdOf($job) === $requestId) {
				return $job;
			}
		}
		$this->fail('No queued RunAutofill job for request ' . $requestId);
	}

	/** @return list<IJob> the queued jobs of the requests of this test */
	private function queuedJobs(): array {
		$jobs = Server::get(IJobList::class)->getJobs(RunAutofill::class, null, 0);
		return array_values(array_filter($jobs, fn (IJob $job): bool => in_array(self::requestIdOf($job), $this->requestIds, true)));
	}

	private static function requestIdOf(IJob $job): string {
		/** @var mixed $argument */
		$argument = $job->getArgument();
		return is_array($argument) && is_string($argument['id'] ?? null) ? $argument['id'] : '';
	}
}
