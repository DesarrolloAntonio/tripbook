/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Editorial stylesheet embedded in standalone offline HTML dossiers.
 * Script-free, mobile-friendly, and print-ready (Save as PDF directly from the offline file).
 */
export const DOSSIER_STANDALONE_CSS = `
:root {
	color-scheme: light;
	--accent: #0b5d8a;
	--accent-dark: #073f5e;
	--accent-soft: #e9f3f9;
	--ink: #182026;
	--muted: #52606d;
	--border: #d9e2ec;
	--surface: #f5f8fa;
	--card: #ffffff;
	--ok: #1b7f46;
	--warn: #b45309;
	--danger: #b91c1c;
}

* {
	box-sizing: border-box;
}

body {
	margin: 0;
	padding: 24px 16px 44px;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
	font-size: 14px;
	line-height: 1.5;
	color: var(--ink);
	background: #eef3f7;
}

.tb-dossier {
	max-width: 860px;
	margin: 0 auto;
	background: var(--card);
	border: 1px solid var(--border);
	border-radius: 14px;
	padding: 30px 34px;
	box-shadow: 0 8px 28px rgba(15, 23, 42, 0.06);
}

.tb-hero {
	margin-bottom: 20px;
	padding-bottom: 18px;
	border-bottom: 2px solid var(--accent);
}

.tb-hero__cover {
	display: block;
	width: 100%;
	height: 270px;
	object-fit: cover;
	border-radius: 10px;
	margin-bottom: 16px;
}

.tb-hero__eyebrow {
	margin: 0 0 3px;
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.1em;
	text-transform: uppercase;
	color: var(--accent);
}

.tb-hero__title {
	margin: 0;
	font-size: 28px;
	line-height: 1.15;
	font-weight: 800;
	color: var(--ink);
	letter-spacing: -0.015em;
}

.tb-hero__subtitle {
	margin: 6px 0 0;
	font-size: 15px;
	color: var(--muted);
}

.tb-stats-bar {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
	gap: 10px;
	margin-top: 14px;
}

.tb-stat {
	padding: 9px 12px;
	border-radius: 8px;
	background: var(--surface);
	border: 1px solid var(--border);
}

.tb-stat__value {
	display: block;
	font-size: 16px;
	font-weight: 700;
	color: var(--accent-dark);
	line-height: 1.2;
}

.tb-stat__label {
	display: block;
	font-size: 11px;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--muted);
	margin-top: 2px;
}

.tb-kpi-row {
	display: flex;
	flex-wrap: wrap;
	gap: 7px;
	margin-top: 12px;
}

.tb-pill {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 3px 10px;
	border-radius: 999px;
	font-size: 12px;
	font-weight: 600;
	background: var(--surface);
	border: 1px solid var(--border);
	color: var(--ink);
}

.tb-pill--accent {
	background: var(--accent-soft);
	border-color: transparent;
	color: var(--accent-dark);
}

.tb-pill--ok {
	background: #e6f5ec;
	border-color: transparent;
	color: var(--ok);
}

.tb-pill--warn {
	background: #fef3c7;
	border-color: transparent;
	color: var(--warn);
}

.tb-pill--danger {
	background: #fee2e2;
	border-color: transparent;
	color: var(--danger);
}

.tb-section {
	margin-top: 22px;
}

.tb-section__title {
	margin: 0 0 10px;
	padding-bottom: 5px;
	border-bottom: 1.5px solid var(--border);
	font-size: 16px;
	font-weight: 700;
	color: var(--accent-dark);
	letter-spacing: 0.01em;
}

.tb-callout {
	padding: 11px 14px;
	border-radius: 8px;
	background: var(--surface);
	border-left: 3px solid var(--accent);
}

.tb-notice {
	margin-top: 14px;
	padding: 9px 12px;
	border-radius: 8px;
	background: #fef9e7;
	border: 1px solid #f5d68a;
	font-size: 12.5px;
	color: #7c4d03;
}

.tb-map-box {
	border: 1px solid var(--border);
	border-radius: 10px;
	overflow: hidden;
	background: var(--surface);
}

.tb-map-box img {
	display: block;
	width: 100%;
	max-height: 340px;
	object-fit: cover;
}

.tb-day-index {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 8px;
	margin-top: 12px;
}

.tb-day-index__item {
	padding: 8px 11px;
	border-radius: 8px;
	border: 1px solid var(--border);
	background: var(--surface);
	font-size: 12.5px;
}

.tb-day-index__title {
	font-weight: 700;
	color: var(--ink);
}

.tb-day-index__meta {
	color: var(--muted);
	font-size: 12px;
}

.tb-md > :first-child {
	margin-top: 0;
}

.tb-md > :last-child {
	margin-bottom: 0;
}

.tb-md p,
.tb-md ul,
.tb-md ol,
.tb-md blockquote {
	margin: 0 0 7px;
}

.tb-md ul,
.tb-md ol {
	padding-left: 20px;
}

.tb-md blockquote {
	border-left: 3px solid var(--accent);
	padding-left: 12px;
	color: var(--muted);
}

.tb-md code {
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 0.92em;
	background: var(--surface);
	padding: 1px 5px;
	border-radius: 4px;
}

.tb-card-list {
	display: flex;
	flex-direction: column;
	gap: 9px;
}

.tb-card-grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px;
}

.tb-card {
	border: 1px solid var(--border);
	border-radius: 9px;
	padding: 11px 14px;
	background: var(--card);
	break-inside: avoid;
}

.tb-card__head {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	justify-content: space-between;
	gap: 8px;
}

.tb-card__title {
	margin: 0;
	font-size: 14.5px;
	font-weight: 700;
}

.tb-card__meta {
	margin: 4px 0 0;
	font-size: 12.5px;
	color: var(--muted);
}

.tb-code {
	display: inline-block;
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 12px;
	font-weight: 700;
	letter-spacing: 0.04em;
	padding: 2px 8px;
	border-radius: 5px;
	background: var(--accent-soft);
	color: var(--accent-dark);
}

.tb-budget-bar {
	height: 7px;
	border-radius: 999px;
	background: var(--surface);
	border: 1px solid var(--border);
	overflow: hidden;
	margin-top: 9px;
}

.tb-budget-bar__fill {
	height: 100%;
	background: var(--ok);
}

.tb-budget-bar__fill--warn {
	background: var(--warn);
}

.tb-budget-bar__fill--danger {
	background: var(--danger);
}

.tb-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
	margin-top: 10px;
}

.tb-table thead {
	display: table-header-group;
}

.tb-table tr {
	break-inside: avoid;
}

.tb-table th,
.tb-table td {
	text-align: left;
	padding: 7px 9px;
	border-bottom: 1px solid var(--border);
	vertical-align: top;
}

.tb-table th {
	background: var(--surface);
	font-weight: 700;
	color: var(--muted);
	font-size: 11.5px;
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.tb-table td.tb-num,
.tb-table th.tb-num {
	text-align: right;
	white-space: nowrap;
	font-variant-numeric: tabular-nums;
}

.tb-checklist-grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 12px;
}

.tb-checklist-group {
	border: 1px solid var(--border);
	border-radius: 9px;
	padding: 10px 12px;
	break-inside: avoid;
}

.tb-checklist-group__title {
	margin: 0 0 7px;
	font-size: 12.5px;
	font-weight: 700;
	color: var(--accent-dark);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}

.tb-checklist-items {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 5px;
}

.tb-checklist-item {
	display: flex;
	align-items: baseline;
	gap: 7px;
	font-size: 13px;
}

.tb-checklist-item--checked {
	color: var(--muted);
	text-decoration: line-through;
}

.tb-day {
	margin-top: 18px;
}

.tb-day__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	padding: 7px 12px;
	margin-bottom: 10px;
	border-radius: 8px;
	background: var(--accent-soft);
	border-left: 4px solid var(--accent);
	break-inside: avoid;
	break-after: avoid;
}

.tb-day__title {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
	color: var(--accent-dark);
}

.tb-day__count {
	font-size: 12px;
	font-weight: 600;
	color: var(--muted);
}

.tb-day__note {
	margin: 0 0 10px;
	padding: 8px 12px;
	border-radius: 8px;
	background: var(--surface);
	font-size: 13px;
}

.tb-leg {
	margin: 5px 0 5px 16px;
	padding-left: 10px;
	border-left: 2px dashed var(--border);
	font-size: 12px;
	color: var(--muted);
}

.tb-stop {
	border: 1px solid var(--border);
	border-radius: 9px;
	padding: 11px 14px;
	margin-bottom: 10px;
	background: var(--card);
}

.tb-stop--compact {
	break-inside: avoid;
}

.tb-stop--single-photo {
	display: grid;
	grid-template-columns: minmax(0, 1fr) 235px;
	gap: 14px;
	align-items: start;
}

.tb-stop__single-img {
	display: block;
	width: 100%;
	aspect-ratio: 16 / 10;
	object-fit: cover;
	border-radius: 6px;
	background: var(--surface);
}

.tb-stop__top {
	break-inside: avoid;
}

.tb-stop__top--with-photos {
	break-after: avoid;
}

.tb-stop__head {
	display: flex;
	align-items: center;
	gap: 9px;
}

.tb-stop__num {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 24px;
	height: 24px;
	padding: 0 6px;
	border-radius: 999px;
	background: var(--accent);
	color: #ffffff;
	font-size: 12px;
	font-weight: 700;
	flex-shrink: 0;
}

.tb-stop__title {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
}

.tb-stop__meta {
	margin: 4px 0 0;
	font-size: 12px;
	color: var(--muted);
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.tb-stop__note {
	margin-top: 7px;
	font-size: 13px;
}

.tb-photo-rows {
	display: flex;
	flex-direction: column;
	gap: 6px;
	margin-top: 9px;
}

.tb-photo-row {
	display: grid;
	gap: 6px;
	break-inside: avoid;
}

.tb-photo-row--1 {
	grid-template-columns: minmax(0, 62%);
}

.tb-photo-row--1 img {
	aspect-ratio: 16 / 10;
}

.tb-photo-row--2 {
	grid-template-columns: repeat(2, minmax(0, 1fr));
}

.tb-photo-row--2 img {
	aspect-ratio: 16 / 10;
}

.tb-photo-row--3 {
	grid-template-columns: repeat(3, minmax(0, 1fr));
}

.tb-photo-row--3 img {
	aspect-ratio: 4 / 3;
}

.tb-photo-row--4 {
	grid-template-columns: repeat(4, minmax(0, 1fr));
}

.tb-photo-row--4 img {
	aspect-ratio: 4 / 3;
}

.tb-photo-row img {
	display: block;
	width: 100%;
	object-fit: cover;
	border-radius: 6px;
	background: var(--surface);
}

.tb-photos__more {
	margin: 5px 0 0;
	font-size: 12px;
	color: var(--muted);
}

.tb-facts {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px 14px;
	margin: 0;
}

.tb-facts__row {
	border: 1px solid var(--border);
	border-radius: 8px;
	padding: 8px 12px;
	background: var(--surface);
	break-inside: avoid;
}

.tb-facts__label {
	margin: 0;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.05em;
	color: var(--muted);
}

.tb-facts__value {
	margin: 3px 0 0;
	font-size: 13.5px;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.tb-tags {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	list-style: none;
	margin: 7px 0 0;
	padding: 0;
}

.tb-tags li {
	padding: 2px 9px;
	border-radius: 999px;
	background: var(--surface);
	border: 1px solid var(--border);
	font-size: 12px;
	color: var(--muted);
}

.tb-place-card {
	display: grid;
	grid-template-columns: 112px minmax(0, 1fr);
	gap: 14px;
	border: 1px solid var(--border);
	border-radius: 9px;
	padding: 11px 13px;
	break-inside: avoid;
}

.tb-place-card--no-thumb {
	grid-template-columns: minmax(0, 1fr);
}

.tb-place-card__thumb {
	width: 112px;
	height: 84px;
	object-fit: cover;
	border-radius: 7px;
	background: var(--surface);
}

.tb-links {
	display: inline-flex;
	flex-wrap: wrap;
	gap: 8px;
}

a {
	color: var(--accent);
	text-decoration: none;
}

a:hover {
	text-decoration: underline;
}

.tb-footer {
	margin-top: 24px;
	padding-top: 10px;
	border-top: 1px solid var(--border);
	font-size: 12px;
	color: var(--muted);
	display: flex;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 8px;
}

@media (max-width: 640px) {
	body {
		padding: 10px 8px 28px;
	}

	.tb-dossier {
		padding: 18px 16px;
		border-radius: 10px;
	}

	.tb-card-grid,
	.tb-checklist-grid,
	.tb-facts {
		grid-template-columns: 1fr;
	}

	.tb-photo-row--3,
	.tb-photo-row--4 {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.tb-photo-row--1 {
		grid-template-columns: 1fr;
	}

	.tb-place-card {
		grid-template-columns: 1fr;
	}

	.tb-stop--single-photo {
		grid-template-columns: 1fr;
	}

	.tb-place-card__thumb {
		width: 100%;
		height: 150px;
	}
}

@media print {
	@page {
		size: a4;
		margin: 13mm 13mm 15mm;
	}

	body {
		padding: 0;
		background: #ffffff;
	}

	.tb-dossier {
		max-width: none;
		border: none;
		border-radius: 0;
		padding: 0;
		box-shadow: none;
	}

	.tb-stat,
	.tb-callout,
	.tb-notice,
	.tb-day-index__item,
	.tb-pill,
	.tb-code,
	.tb-budget-bar,
	.tb-budget-bar__fill,
	.tb-day__head,
	.tb-day__note,
	.tb-stop__num,
	.tb-facts__row,
	.tb-table th {
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
	}
}
`
