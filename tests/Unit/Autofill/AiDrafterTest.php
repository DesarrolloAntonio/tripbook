<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Tests\Unit\Autofill;

use OCA\Tripbook\Autofill\AiDrafter;
use OCA\Tripbook\Autofill\Facts;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\TaskProcessing\Exception\PreConditionNotMetException;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\TextToText;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** Never talks to a real AI: the TaskProcessing manager is a mock. */
final class AiDrafterTest extends TestCase {
	private IManager&MockObject $taskProcessing;
	private AiDrafter $drafter;

	protected function setUp(): void {
		$this->taskProcessing = $this->createMock(IManager::class);
		$this->drafter = new AiDrafter($this->taskProcessing, new PlaceValidator(), new NullLogger());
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
			mainImage: null,
		);
	}

	private static function finishedTask(int $status, string $reply): Task {
		$task = new Task(TextToText::ID, ['input' => ''], 'tripbook', 'alice');
		$task->setStatus($status);
		$task->setOutput(['output' => $reply]);
		return $task;
	}

	public function testParsesValidJson(): void {
		$fields = $this->drafter->parse('{"category": "place", "description": "A **tower**.\n\nIn Paris.", "tags": ["Tower", " paris "], "locationText": "Paris, Île-de-France"}');

		$this->assertSame([
			'category' => 'place',
			'description' => "A **tower**.\n\nIn Paris.",
			'tags' => ['tower', 'paris'],
			'locationText' => 'Paris, Île-de-France',
		], $fields);
	}

	public function testExtractsJsonFromFencedOutput(): void {
		$fields = $this->drafter->parse("Here is the entry:\n```json\n{\"category\": \"hotel\", \"tags\": []}\n```\nEnjoy!");

		$this->assertSame(['category' => 'hotel', 'tags' => []], $fields);
	}

	public function testDropsInvalidFields(): void {
		$tags = array_map(static fn (int $i): string => 'tag ' . $i, range(1, 30));
		$fields = $this->drafter->parse(json_encode([
			'category' => 'museum',
			'description' => 'Fine',
			'tags' => [...$tags, 'TAG 1', str_repeat('x', 65), 7],
			'locationText' => '<script>alert(1)</script>Paris',
			'name' => 'Not asked for',
			'link' => 'https://example.org',
		], JSON_THROW_ON_ERROR));

		$this->assertSame(['description' => 'Fine', 'tags' => array_slice($tags, 0, AiDrafter::MAX_TAGS)], $fields);
	}

	public function testDropsDescriptionWithHtml(): void {
		$this->assertSame([], $this->drafter->parse('{"description": "Nice <img src=x onerror=alert(1)>"}'));
	}

	public function testNonJsonReturnsEmpty(): void {
		$this->assertSame([], $this->drafter->parse('Sorry, I cannot help with that.'));
		$this->assertSame([], $this->drafter->parse('{not json}'));
		$this->assertSame([], $this->drafter->parse('["place"]'));
	}

	public function testPromptNamesTheLanguageAndHoldsTheFacts(): void {
		$location = ['lat' => 48.8584, 'lon' => 2.2945, 'label' => 'Eiffel Tower, Paris, France'];
		$facts = json_encode(['place' => self::facts(), 'location' => $location], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
		$expected = 'You write entries for a travel places library. Using ONLY the facts below, reply with a single JSON object and nothing else: {"category": one of "general","place","hotel","tour","route"; "description": 2 to 4 short paragraphs in Markdown, in French; "tags": up to 8 short lowercase tags in French; "locationText": "Town, Region"}. Do not invent prices, opening hours, phone numbers or facts not present below. Facts: ' . $facts;

		$this->assertSame($expected, AiDrafter::prompt(self::facts(), $location, 'fr'));
	}

	public function testScheduleQueuesATaskForTheRequest(): void {
		$this->taskProcessing->expects($this->once())->method('scheduleTask')
			->with($this->callback(static fn (Task $task): bool => $task->getTaskTypeId() === TextToText::ID
				&& $task->getUserId() === 'alice'
				&& $task->getAppId() === 'tripbook'
				&& $task->getCustomId() === 'request-1'
				&& $task->getInput() === ['input' => 'the prompt']));

		$this->assertTrue($this->drafter->schedule('alice', 'request-1', 'the prompt'));
	}

	public function testScheduleReportsATaskThatCannotBeQueued(): void {
		$this->taskProcessing->method('scheduleTask')->willThrowException(new PreConditionNotMetException('No provider'));

		$this->assertFalse($this->drafter->schedule('alice', 'request-1', 'the prompt'));
	}

	public function testFieldsOfParsesTheReplyOfATask(): void {
		$this->assertSame(['category' => 'place'], $this->drafter->fieldsOf(self::finishedTask(Task::STATUS_SUCCESSFUL, '{"category": "place"}')));
	}

	public function testFieldsOfATaskWithoutReplyAreEmpty(): void {
		$task = new Task(TextToText::ID, ['input' => ''], 'tripbook', 'alice');

		$this->assertSame([], $this->drafter->fieldsOf($task));
	}
}
