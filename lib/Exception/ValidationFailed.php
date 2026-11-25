<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Viajes contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Viajes\Exception;

/**
 * Submitted fields failed validation. Carries one message per offending field.
 */
final class ValidationFailed extends \RuntimeException {
	/**
	 * @param array<string, string> $errors field name => message
	 */
	public function __construct(
		public readonly array $errors,
	) {
		parent::__construct('Validation failed: ' . implode(', ', array_keys($errors)));
	}
}
