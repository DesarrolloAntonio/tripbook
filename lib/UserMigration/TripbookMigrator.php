<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Tripbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Tripbook\UserMigration;

use OCA\Tripbook\AppInfo\Application;
use OCP\IL10N;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\IMigrator;
use OCP\UserMigration\ISizeEstimationMigrator;
use OCP\UserMigration\TMigratorBasicVersionHandling;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Takes a user's Tripbook data along with the user migration app (`occ user:export` and
 * `user:import`). The work is in UserDataExporter and UserDataImporter.
 */
final class TripbookMigrator implements IMigrator, ISizeEstimationMigrator {
	use TMigratorBasicVersionHandling;

	/** @psalm-suppress PossiblyUnusedMethod built by the DI container */
	public function __construct(
		private readonly UserDataExporter $exporter,
		private readonly UserDataImporter $importer,
		private readonly IL10N $l10n,
	) {
		// Set here: the trait declares the property with its own default.
		$this->version = ExportLayout::SCHEMA_VERSION;
	}

	#[\Override]
	public function getEstimatedExportSize(IUser $user): int|float {
		return $this->exporter->estimateKib($user->getUID());
	}

	#[\Override]
	public function export(IUser $user, IExportDestination $exportDestination, OutputInterface $output): void {
		$this->exporter->export($user->getUID(), $exportDestination, $output);
	}

	#[\Override]
	public function import(IUser $user, IImportSource $importSource, OutputInterface $output): void {
		if ($importSource->getMigratorVersion($this->getId()) === null) {
			$output->writeln('No Tripbook data in the export, skipping.');
			return;
		}
		$this->importer->import($user->getUID(), $importSource, $output);
	}

	#[\Override]
	public function getId(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Tripbook');
	}

	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Places, categories, collections, trips, photo links and settings of Tripbook. The photo files move with the Files.');
	}
}
