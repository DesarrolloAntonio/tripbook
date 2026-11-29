<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\Listener;

use OCA\Tripbook\AppInfo\Application;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Loads the script and styles that draw a place link as a card wherever a page renders links.
 *
 * @template-implements IEventListener<Event>
 */
final class RenderReferenceListener implements IEventListener {
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof RenderReferenceEvent) {
			Util::addScript(Application::APP_ID, 'tripbook-reference');
			Util::addStyle(Application::APP_ID, 'tripbook-reference');
		}
	}
}
