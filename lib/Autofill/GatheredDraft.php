<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Autofill;

/**
 * What AutofillPipeline gathered from the web: the draft so far and, when the AI is to write
 * the texts, the prompt for it.
 */
final readonly class GatheredDraft {
	public function __construct(
		public Draft $draft,
		public ?string $aiPrompt,
	) {
	}
}
