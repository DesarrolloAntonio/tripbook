<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Integration\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\Autofill\AiDrafter;
use OCA\Tripbook\Autofill\AutofillAvailability;
use OCA\Tripbook\Autofill\AutofillPipeline;
use OCA\Tripbook\Autofill\AutofillService;
use OCA\Tripbook\Autofill\CategoryMapper;
use OCA\Tripbook\Autofill\CommonsClient;
use OCA\Tripbook\Autofill\Facts;
use OCA\Tripbook\Autofill\WikiClient;
use OCA\Tripbook\BackgroundJob\ExpireAutofill;
use OCA\Tripbook\BackgroundJob\RunAutofill;
use OCA\Tripbook\ConfigLexicon;
use OCA\Tripbook\Controller\AutofillController;
use OCA\Tripbook\Db\AutofillRequest;
use OCA\Tripbook\Db\AutofillRequestRepository;
use OCA\Tripbook\Http\NominatimClient;
use OCA\Tripbook\Listener\AutofillTaskListener;
use OCA\Tripbook\Service\CurrentUser;
use OCA\Tripbook\Service\GeocodeService;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Server;
use OCP\TaskProcessing\Events\TaskFailedEvent;
use OCP\TaskProcessing\Events\TaskSuccessfulEvent;
use OCP\TaskProcessing\Exception\PreConditionNotMetException;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\TextToText;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * POST, the background job and GET, wired by hand: Nominatim, Wikipedia, Commons and the AI
 * are mocks, so nothing leaves the machine. The job list is a mock that records the queued
 * job, which the test then runs itself.
 */
final class AutofillFlowTest extends TestCase {
	use AssertsJsonObjects;

	private const array LOCATION = ['lat' => 48.8584, 'lon' => 2.2945, 'label' => 'Eiffel Tower, Paris, France'];
	private const array SUGGESTION = [
		'thumbUrl' => 'https://upload.wikimedia.org/thumb/tower.jpg',
		'fullUrl' => 'https://upload.wikimedia.org/tower.jpg',
		'pageUrl' => 'https://commons.wikimedia.org/wiki/File:Tower.jpg',
		'author' => 'Jane Doe',
		'license' => 'CC BY-SA 4.0',
		'licenseUrl' => 'https://creativecommons.org/licenses/by-sa/4.0',
	];

	private IAppConfig $config;
	private NominatimClient&MockObject $nominatim;
	private WikiClient&MockObject $wiki;
	private CommonsClient&MockObject $commons;
	private ITaskProcessingManager&MockObject $taskProcessing;
	private IJobList&MockObject $jobs;
	private AutofillService $service;
	private AiDrafter $ai;
	/** @var list<mixed> arguments of the queued RunAutofill jobs */
	private array $queued = [];
	/** @var list<Task> the scheduled text generation tasks */
	private array $scheduled = [];
	/** Whether the AI provider takes tasks */
	private bool $providerAccepts = true;
	/** @var list<array{lat: float, lon: float, label: string}> what Nominatim answers */
	private array $locations = [self::LOCATION];
	private string $userId;
	private string $otherUserId;
	private string $query;

	protected function setUp(): void {
		$this->config = Server::get(IAppConfig::class);
		$this->nominatim = $this->createMock(NominatimClient::class);
		$this->wiki = $this->createMock(WikiClient::class);
		$this->commons = $this->createMock(CommonsClient::class);
		$this->taskProcessing = $this->createMock(ITaskProcessingManager::class);
		$this->jobs = $this->createMock(IJobList::class);
		$this->jobs->method('add')->willReturnCallback(function (string $class, mixed $argument): void {
			$this->assertSame(RunAutofill::class, $class);
			$this->queued[] = $argument;
		});

		$this->taskProcessing->method('scheduleTask')->willReturnCallback(function (Task $task): void {
			if (!$this->providerAccepts) {
				throw new PreConditionNotMetException('No provider');
			}
			$this->scheduled[] = $task;
		});

		$validator = new PlaceValidator();
		$availability = new AutofillAvailability($this->config, $this->taskProcessing);
		$this->ai = new AiDrafter($this->taskProcessing, $validator, new NullLogger());
		$this->service = new AutofillService(
			Server::get(AutofillRequestRepository::class),
			$availability,
			new AutofillPipeline(
				new GeocodeService($this->nominatim, Server::get(ICacheFactory::class)),
				$this->wiki,
				$this->commons,
				new CategoryMapper(),
				$validator,
				$availability,
			),
			$this->ai,
			$this->jobs,
			Server::get(ITimeFactory::class),
			new NullLogger(),
		);

		$suffix = bin2hex(random_bytes(6));
		$this->userId = 'autofill-' . $suffix;
		$this->otherUserId = 'autofill-other-' . $suffix;
		// Unique per test: the geocoding cache is shared and outlives the test.
		$this->query = 'eiffel tower ' . $suffix;
		$this->nominatim->method('search')->willReturnCallback(fn (): array => $this->locations);
		$this->commons->method('suggest')->willReturn([self::SUGGESTION]);
	}

	protected function tearDown(): void {
		$this->config->deleteKey(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED);
		$connection = Server::get(IDBConnection::class);
		$qb = $connection->getQueryBuilder();
		$qb->delete(AutofillRequestRepository::TABLE)
			->where($qb->expr()->in('user_id', $qb->createNamedParameter([$this->userId, $this->otherUserId], IQueryBuilder::PARAM_STR_ARRAY)))
			->executeStatement();
	}

	private function controller(?string $userId = null): AutofillController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId ?? $this->userId);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new AutofillController(
			Server::get(IRequest::class),
			$this->service,
			new AutofillAvailability($this->config, $this->taskProcessing),
			new CurrentUser($session),
			Server::get(IFactory::class),
		);
	}

	private static function facts(): Facts {
		return new Facts(
			title: 'Eiffel Tower',
			summary: 'The Eiffel Tower is a wrought-iron lattice tower in Paris.',
			lang: 'en',
			pageUrl: 'https://en.wikipedia.org/wiki/Eiffel_Tower',
			wikidataId: 'Q243',
			website: 'https://www.toureiffel.paris/',
			lat: 48.85826,
			lon: 2.2945,
			instanceOf: ['Q570116'],
			commonsCategory: 'Eiffel Tower',
			mainImage: 'Tour Eiffel.jpg',
		);
	}

	private function withAi(bool $available): void {
		$this->taskProcessing->method('getAvailableTaskTypeIds')->willReturn($available ? [TextToText::ID] : []);
	}

	/** POSTs the query and returns the id of the draft. */
	private function start(string $query, ?string $lang = 'en'): string {
		$response = $this->controller()->create($query, $lang);
		$this->assertSame(202, $response->getStatus(), json_encode($response->getData()));
		/** @var array{id: string} $data */
		$data = $response->getData();
		return $data['id'];
	}

	private function runQueuedJobs(): void {
		foreach ($this->queued as $argument) {
			$job = new RunAutofill(Server::get(ITimeFactory::class), $this->service);
			$job->setArgument($argument);
			$job->start($this->jobs);
		}
		$this->queued = [];
	}

	/** Lets the AI provider end every scheduled task, the way TaskProcessing reports it. */
	private function finishScheduledTasks(?string $reply): void {
		$listener = new AutofillTaskListener($this->service, $this->ai, new NullLogger());
		foreach ($this->scheduled as $task) {
			if ($reply === null) {
				$task->setStatus(Task::STATUS_FAILED);
				$listener->handle(new TaskFailedEvent($task, 'provider down'));
			} else {
				$task->setStatus(Task::STATUS_SUCCESSFUL);
				$task->setOutput(['output' => $reply]);
				$listener->handle(new TaskSuccessfulEvent($task));
			}
		}
		$this->scheduled = [];
	}

	/** @return array{status: string, draft: ?array<string, mixed>, sources: list<array{kind: string, url: ?string}>} */
	private function fetch(string $id): array {
		$response = $this->controller()->show($id);
		$this->assertSame(200, $response->getStatus());
		/** @var array{status: string, draft: ?array<string, mixed>, sources: list<array{kind: string, url: ?string}>} */
		return json_decode((string)json_encode($response->getData()), true);
	}

	public function testDraftWithoutAi(): void {
		$this->withAi(false);
		$this->wiki->expects($this->once())->method('lookup')->with($this->query, 'en', 48.8584, 2.2945)->willReturn(self::facts());
		$this->taskProcessing->expects($this->never())->method('scheduleTask');

		$id = $this->start($this->query);
		$this->assertSame(['status' => 'running', 'draft' => null, 'sources' => []], $this->fetch($id));
		$this->runQueuedJobs();
		$result = $this->fetch($id);

		$this->assertSame('done', $result['status']);
		self::assertSameObject([
			'name' => 'Eiffel Tower',
			'latitude' => 48.8584,
			'longitude' => 2.2945,
			'locationText' => 'Eiffel Tower, Paris, France',
			'category' => 'place',
			'description' => 'The Eiffel Tower is a wrought-iron lattice tower in Paris.',
			'tags' => [],
			'link' => 'https://www.toureiffel.paris/',
			'photoSuggestions' => [self::SUGGESTION],
			'fieldSources' => [
				'name' => 'wikipedia',
				'latitude' => 'osm',
				'longitude' => 'osm',
				'locationText' => 'osm',
				'description' => 'wikipedia',
				'category' => 'wikidata',
				'link' => 'wikidata',
			],
		], $result['draft']);
		self::assertSameObject([
			['kind' => 'osm', 'url' => 'https://www.openstreetmap.org/?mlat=48.8584&mlon=2.2945#map=17/48.8584/2.2945'],
			['kind' => 'wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Eiffel_Tower'],
			['kind' => 'wikidata', 'url' => 'https://www.wikidata.org/wiki/Q243'],
			['kind' => 'commons', 'url' => 'https://commons.wikimedia.org/wiki/Category:Eiffel_Tower'],
		], $result['sources']);
	}

	public function testDraftWithAiMergesAndMarksSources(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());

		$id = $this->start($this->query);
		$this->runQueuedJobs();
		$this->assertSame(['status' => 'running', 'draft' => null, 'sources' => []], $this->fetch($id), 'running until the AI answered');
		$this->assertCount(1, $this->scheduled);
		$this->assertSame($id, $this->scheduled[0]->getCustomId());
		$this->finishScheduledTasks('{"category": "museum", "description": "An iron **tower**.", "tags": ["Iron", "views"], "locationText": "Paris, Île-de-France"}');
		$result = $this->fetch($id);

		$this->assertSame('done', $result['status']);
		$draft = $result['draft'];
		$this->assertNotNull($draft);
		$this->assertSame('place', $draft['category'], 'an invalid AI category keeps the Wikidata one');
		$this->assertSame('An iron **tower**.', $draft['description']);
		$this->assertSame(['iron', 'views'], $draft['tags']);
		$this->assertSame('Paris, Île-de-France', $draft['locationText']);
		$this->assertSame('Eiffel Tower', $draft['name']);
		self::assertSameObject([self::SUGGESTION], $draft['photoSuggestions']);
		self::assertSameObject(['name' => 'wikipedia', 'latitude' => 'osm', 'longitude' => 'osm', 'locationText' => 'ai', 'description' => 'ai', 'category' => 'wikidata', 'link' => 'wikidata', 'tags' => 'ai'], $draft['fieldSources']);
		self::assertContainsObject(['kind' => 'ai', 'url' => null], $result['sources']);
		self::assertContainsObject(['kind' => 'wikipedia', 'url' => 'https://en.wikipedia.org/wiki/Eiffel_Tower'], $result['sources']);
	}

	public function testAiFailureKeepsBaseDraft(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());

		$id = $this->start($this->query);
		$this->runQueuedJobs();
		$this->finishScheduledTasks(null);
		$result = $this->fetch($id);

		$this->assertBaseDraft($result);
	}

	public function testAiThatCannotBeScheduledKeepsBaseDraft(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$this->providerAccepts = false;

		$id = $this->start($this->query);
		$this->runQueuedJobs();

		$this->assertBaseDraft($this->fetch($id));
	}

	public function testTasksOfOtherAppsAreIgnored(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$id = $this->start($this->query);
		$this->runQueuedJobs();

		$foreign = new Task(TextToText::ID, ['input' => ''], 'another_app', $this->userId, $id);
		$foreign->setOutput(['output' => '{"description": "Not ours."}']);
		(new AutofillTaskListener($this->service, $this->ai, new NullLogger()))->handle(new TaskSuccessfulEvent($foreign));

		$this->assertSame('running', $this->fetch($id)['status']);
	}

	public function testATaskOfAnotherUserDoesNotFinishTheRequest(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$id = $this->start($this->query);
		$this->runQueuedJobs();

		$foreign = new Task(TextToText::ID, ['input' => ''], Application::APP_ID, 'somebody-else', $id);
		$foreign->setOutput(['output' => '{"description": "Not yours."}']);
		(new AutofillTaskListener($this->service, $this->ai, new NullLogger()))->handle(new TaskSuccessfulEvent($foreign));

		$this->assertSame('running', $this->fetch($id)['status']);
	}

	public function testARequestThatTimedOutStaysAsItEndedWhenItsAnswerComesLate(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$id = $this->start($this->query);
		$this->runQueuedJobs();
		$this->backdate($id, AutofillRequest::RUNNING_TIMEOUT_SECONDS + 60);
		$this->expire();
		$ended = $this->fetch($id);

		$this->finishScheduledTasks('{"description": "Too late."}');

		$this->assertSame($ended, $this->fetch($id));
	}

	public function testPipelineFailureMarksTheRequestFailed(): void {
		$this->withAi(false);
		$this->wiki->method('lookup')->willThrowException(new \RuntimeException('Wikipedia broke'));
		$id = $this->start($this->query);

		$thrown = null;
		try {
			$this->service->run($id);
		} catch (\RuntimeException $e) {
			$thrown = $e;
		}

		$this->assertSame('Wikipedia broke', $thrown?->getMessage(), 'the error reaches the job, which logs it');
		$this->assertSame(['status' => 'failed', 'draft' => null, 'sources' => []], $this->fetch($id));
	}

	public function testRunningQueryIsReused(): void {
		$first = $this->start($this->query);

		$this->assertSame($first, $this->start($this->query));
		$this->assertCount(1, $this->queued, 'no second job while the first is running');
	}

	public function testFailedQueryIsTriedAgain(): void {
		$this->withAi(false);
		$this->locations = [];
		$this->wiki->method('lookup')->willReturn(null);
		$first = $this->start($this->query);
		$this->runQueuedJobs();

		$this->assertNotSame($first, $this->start($this->query));
	}

	/** @param array{status: string, draft: ?array<string, mixed>, sources: list<array{kind: string, url: ?string}>} $result */
	private function assertBaseDraft(array $result): void {
		$this->assertSame('done', $result['status']);
		$this->assertNotNull($result['draft']);
		$this->assertSame('The Eiffel Tower is a wrought-iron lattice tower in Paris.', $result['draft']['description']);
		$this->assertNotContains('ai', $result['draft']['fieldSources']);
		$this->assertNotContains('ai', array_column($result['sources'], 'kind'));
	}

	public function testNothingFoundFails(): void {
		$this->withAi(false);
		$this->locations = [];
		$this->wiki->method('lookup')->willReturn(null);

		$id = $this->start($this->query);
		$this->runQueuedJobs();

		$this->assertSame(['status' => 'failed', 'draft' => null, 'sources' => []], $this->fetch($id));
	}

	public function testAJobQueuedBeforeTheAutofillWasSwitchedOffFails(): void {
		$this->withAi(false);
		$this->wiki->expects($this->never())->method('lookup');
		$id = $this->start($this->query);

		$this->config->setValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, false);
		$this->runQueuedJobs();

		$this->assertSame(['status' => 'failed', 'draft' => null, 'sources' => []], $this->fetch($id));
	}

	public function testAiIsNotAvailableWhileTheAutofillIsOff(): void {
		$this->withAi(true);
		$availability = new AutofillAvailability($this->config, $this->taskProcessing);
		$this->assertTrue($availability->isAiAvailableFor($this->userId));

		$this->config->setValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, false);

		$this->assertFalse($availability->isAiAvailableFor($this->userId));
	}

	public function testExpireEndsAStuckRunWithItsWebDraft(): void {
		$this->withAi(true);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$id = $this->start($this->query);
		$this->runQueuedJobs(); // gathered, now waiting for an AI task that never reports
		$this->backdate($id, AutofillRequest::RUNNING_TIMEOUT_SECONDS + 60);

		$this->expire();

		$this->assertBaseDraft($this->fetch($id));
	}

	public function testExpireFailsAStuckRunWithoutDraft(): void {
		$id = $this->start($this->query); // its job never ran
		$this->backdate($id, AutofillRequest::RUNNING_TIMEOUT_SECONDS + 60);

		$this->expire();

		$this->assertSame(['status' => 'failed', 'draft' => null, 'sources' => []], $this->fetch($id));
	}

	public function testExpireLeavesARecentRunAlone(): void {
		$id = $this->start($this->query);
		$this->backdate($id, AutofillRequest::RUNNING_TIMEOUT_SECONDS - 60);

		$this->expire();

		$this->assertSame('running', $this->fetch($id)['status']);
	}

	public function testAnExpiredRunIsNotReused(): void {
		$first = $this->start($this->query);
		$this->backdate($first, AutofillRequest::RUNNING_TIMEOUT_SECONDS + 60);

		$this->assertNotSame($first, $this->start($this->query));
	}

	private function expire(): void {
		$job = new ExpireAutofill(Server::get(ITimeFactory::class), $this->service);
		$job->start($this->jobs);
	}

	private function backdate(string $id, int $seconds): void {
		$qb = Server::get(IDBConnection::class)->getQueryBuilder();
		$qb->update(AutofillRequestRepository::TABLE)
			->set('created_at', $qb->createNamedParameter(new \DateTimeImmutable('@' . (time() - $seconds)), IQueryBuilder::PARAM_DATETIME_IMMUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id)))
			->executeStatement();
	}

	public function testDisabledReturns403(): void {
		$this->config->setValueBool(Application::APP_ID, ConfigLexicon::AUTOFILL_ENABLED, false);

		$response = $this->controller()->create($this->query, 'en');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['autofill' => 'disabled'], self::errorsOf($response));
		$this->assertSame([], $this->queued);
	}

	public function testInvalidInputReturns400(): void {
		$this->assertSame(['query' => 'must have 1 to 200 characters'], self::errorsOf($this->controller()->create('   ', 'en')));
		$this->assertSame(['query' => 'must have 1 to 200 characters'], self::errorsOf($this->controller()->create(str_repeat('a', 201), 'en')));
		$this->assertSame(['query' => 'must have 1 to 200 characters'], self::errorsOf($this->controller()->create(str_repeat('İ', 150), 'en')), 'longer once in lower case');
		$this->assertSame(['lang' => 'must be a language code such as "en" or "de_DE"'], self::errorsOf($this->controller()->create('tower', 'evil.example.org/#')));
		$this->assertSame([], $this->queued);
	}

	public function testCachedQueryReusesDraft(): void {
		$this->withAi(false);
		$this->wiki->expects($this->exactly(2))->method('lookup')->willReturn(self::facts());

		$first = $this->start($this->query);
		$this->runQueuedJobs();

		$this->assertSame($first, $this->start('  ' . str_replace(' ', "  \t", mb_strtoupper($this->query)) . ' '));
		$this->assertSame([], $this->queued, 'no second job for a cached draft');
		$this->assertNotSame($first, $this->start($this->query, 'fr'), 'another language is another draft');
		$this->runQueuedJobs();
	}

	public function testForeignIdIs404(): void {
		$this->withAi(false);
		$this->wiki->method('lookup')->willReturn(self::facts());
		$id = $this->start($this->query);

		$this->assertSame(404, $this->controller($this->otherUserId)->show($id)->getStatus());
		$this->assertSame(404, $this->controller()->show('not-an-id')->getStatus());
	}

	/** @return array<string, string> */
	private static function errorsOf(DataResponse $response): array {
		/** @var array{errors: array<string, string>} $data */
		$data = $response->getData();
		return $data['errors'];
	}
}
