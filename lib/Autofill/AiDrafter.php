<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

use OCA\Tripbook\AppInfo\Application;
use OCA\Tripbook\ResponseDefinitions;
use OCA\Tripbook\Sync\Validator\PlaceValidator;
use OCP\TaskProcessing\Exception\Exception as TaskProcessingException;
use OCP\TaskProcessing\IManager as ITaskProcessingManager;
use OCP\TaskProcessing\Task;
use OCP\TaskProcessing\TaskTypes\TextToText;
use Psr\Log\LoggerInterface;

/**
 * Drafts the category, description, tags and location text of a place from the gathered facts
 * with the instance's text generation (TaskProcessing, any provider the admin installed).
 *
 * The task is scheduled, not awaited: the provider answers whenever its worker runs, and
 * AutofillTaskListener hands the finished task back (customId = the autofill request id).
 *
 * The reply of the model is untrusted input: only the fields asked for are read, and only
 * values that pass the place rules (plus no HTML anywhere) are kept.
 *
 * @psalm-import-type TripbookGeocodeResult from ResponseDefinitions
 */
final class AiDrafter {
	public const int MAX_TAGS = 8;
	public const string PROMPT = 'You write entries for a travel places library. Using ONLY the facts below, reply with a single JSON object and nothing else: {"category": one of "general","place","hotel","tour","route"; "description": 2 to 4 short paragraphs in Markdown, in {lang}; "tags": up to 8 short lowercase tags in {lang}; "locationText": "Town, Region"}. Do not invent prices, opening hours, phone numbers or facts not present below. Facts: {facts}';

	/** The fields the model is asked for; anything else in its reply is ignored. */
	private const array FIELDS = ['category', 'description', 'tags', 'locationText'];
	/** The start of an HTML tag, comment or declaration. */
	private const string MARKUP = '/<[a-z\/!?]/i';
	private const int JSON_DEPTH = 8;
	private const int FACTS_JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly ITaskProcessingManager $taskProcessing,
		private readonly PlaceValidator $validator,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * The request to the model for a place.
	 *
	 * @param TripbookGeocodeResult|null $location what the geocoder found for the query
	 * @param string $lang language code the texts are written in
	 */
	public static function prompt(Facts $facts, ?array $location, string $lang): string {
		return strtr(self::PROMPT, [
			'{lang}' => self::languageName($lang),
			'{facts}' => json_encode(['place' => $facts, 'location' => $location], self::FACTS_JSON),
		]);
	}

	/**
	 * Asks the AI to answer `prompt` for autofill request `requestId`.
	 *
	 * @return bool false when the task could not be scheduled (logged)
	 */
	public function schedule(string $userId, string $requestId, string $prompt): bool {
		$task = new Task(TextToText::ID, ['input' => $prompt], Application::APP_ID, $userId, $requestId);
		try {
			$this->taskProcessing->scheduleTask($task);
			return true;
		} catch (TaskProcessingException $e) {
			$this->logger->warning('Autofill could not schedule the text generation task: {error}', [
				'app' => Application::APP_ID,
				'error' => $e::class . ': ' . $e->getMessage(),
			]);
			return false;
		}
	}

	/**
	 * The valid drafted fields of a successful task; [] when its reply is not usable.
	 *
	 * @return array<string, mixed>
	 */
	public function fieldsOf(Task $task): array {
		/** @var mixed $reply */
		$reply = $task->getOutput()['output'] ?? null;
		if (!is_string($reply)) {
			$this->logger->warning('The autofill text generation task {id} ended without a reply', [
				'app' => Application::APP_ID,
				'id' => $task->getId(),
			]);
			return [];
		}
		return $this->parse($reply);
	}

	/**
	 * The valid fields of a reply; [] when it holds no JSON object.
	 *
	 * @return array<string, mixed>
	 */
	public function parse(string $reply): array {
		$object = self::jsonObjectIn($reply);
		if ($object === null) {
			return [];
		}
		$fields = [];
		foreach (self::FIELDS as $field) {
			if (array_key_exists($field, $object) && !self::hasMarkup($object[$field])) {
				/** @psalm-suppress MixedAssignment validated below */
				$fields[$field] = $object[$field];
			}
		}
		/** @var mixed $tags */
		$tags = $fields['tags'] ?? null;
		if (is_array($tags) && array_is_list($tags)) {
			$fields['tags'] = self::draftTags($tags);
		}
		return $this->validator->validFields($fields);
	}

	/** "fr" → "French"; models follow a language name more reliably than a code. */
	private static function languageName(string $lang): string {
		// intl is recommended, not required, by Nextcloud; the code is understood too.
		return extension_loaded('intl') ? \Locale::getDisplayLanguage($lang, 'en') : $lang;
	}

	/**
	 * The JSON object in a reply, which models like to wrap in prose or a Markdown code fence.
	 *
	 * @return array<array-key, mixed>|null
	 */
	private static function jsonObjectIn(string $reply): ?array {
		$start = strpos($reply, '{');
		$end = strrpos($reply, '}');
		if ($start === false || $end === false || $end < $start) {
			return null;
		}
		/** @var mixed $decoded */
		$decoded = json_decode(substr($reply, $start, $end - $start + 1), true, self::JSON_DEPTH);
		return is_array($decoded) && !array_is_list($decoded) ? $decoded : null;
	}

	/**
	 * Lowercase and trimmed, without duplicates, markup or tags that are not strings or are too
	 * long; at most MAX_TAGS.
	 *
	 * @param list<mixed> $tags
	 * @return list<string>
	 */
	private static function draftTags(array $tags): array {
		$kept = [];
		/** @var mixed $tag */
		foreach ($tags as $tag) {
			if (!is_string($tag)) {
				continue;
			}
			$tag = mb_strtolower(trim($tag));
			if ($tag !== '' && mb_strlen($tag) <= PlaceValidator::MAX_TAG_LENGTH && !self::hasMarkup($tag) && !in_array($tag, $kept, true)) {
				$kept[] = $tag;
			}
		}
		return array_slice($kept, 0, self::MAX_TAGS);
	}

	private static function hasMarkup(mixed $value): bool {
		return is_string($value) && preg_match(self::MARKUP, $value) === 1;
	}
}
