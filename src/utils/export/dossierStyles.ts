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
	--accent: #00679e;
	--accent-soft: #e8f3fa;
	--ink: #1b1f23;
	--muted: #586069;
	--border: #dce2e8;
	--surface: #f7f9fb;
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
	padding: 28px 18px 48px;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
	font-size: 14px;
	line-height: 1.55;
	color: var(--ink);
	background: #f1f4f8;
}

.tb-dossier {
	max-width: 860px;
	margin: 0 auto;
	background: var(--card);
	border: 1px solid var(--border);
	border-radius: 14px;
	padding: 32px 36px;
	box-shadow: 0 6px 24px rgba(15, 23, 42, 0.06);
}

.tb-hero {
	margin-bottom: 24px;
	padding-bottom: 20px;
	border-bottom: 2px solid var(--accent-soft);
}

.tb-hero__cover {
	display: block;
	width: 100%;
	max-height: 280px;
	object-fit: cover;
	border-radius: 10px;
	margin-bottom: 18px;
}

.tb-hero__eyebrow {
	margin: 0 0 4px;
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--accent);
}

.tb-hero__title {
	margin: 0;
	font-size: 28px;
	line-height: 1.2;
	font-weight: 700;
	color: var(--ink);
}

.tb-hero__subtitle {
	margin: 6px 0 0;
	font-size: 15px;
	color: var(--muted);
}

.tb-kpi-row {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 14px;
}

.tb-pill {
	display: inline-flex;
	align-items: center;
	gap: 5px;
	padding: 4px 10px;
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
	color: var(--accent);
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
	margin-top: 26px;
}

.tb-section__title {
	margin: 0 0 12px;
	padding-bottom: 6px;
	border-bottom: 1px solid var(--border);
	font-size: 16px;
	font-weight: 700;
	color: var(--accent);
	letter-spacing: 0.01em;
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
	max-height: 360px;
	object-fit: cover;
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
	margin: 0 0 8px;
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
	gap: 10px;
}

.tb-card {
	border: 1px solid var(--border);
	border-radius: 10px;
	padding: 12px 14px;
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
	font-size: 15px;
	font-weight: 700;
}

.tb-card__meta {
	margin: 4px 0 0;
	font-size: 13px;
	color: var(--muted);
}

.tb-code {
	display: inline-block;
	font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
	font-size: 12px;
	font-weight: 700;
	letter-spacing: 0.04em;
	padding: 2px 8px;
	border-radius: 6px;
	background: var(--accent-soft);
	color: var(--accent);
}

.tb-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
}

.tb-table th,
.tb-table td {
	text-align: left;
	padding: 8px 10px;
	border-bottom: 1px solid var(--border);
	vertical-align: top;
}

.tb-table th {
	background: var(--surface);
	font-weight: 700;
	color: var(--muted);
	font-size: 12px;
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
	gap: 14px;
}

.tb-checklist-group {
	border: 1px solid var(--border);
	border-radius: 10px;
	padding: 10px 12px;
	break-inside: avoid;
}

.tb-checklist-group__title {
	margin: 0 0 8px;
	font-size: 13px;
	font-weight: 700;
	color: var(--accent);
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
	align-items: baseline;
	justify-content: space-between;
	gap: 8px;
	padding: 6px 10px;
	margin-bottom: 10px;
	border-radius: 8px;
	background: var(--surface);
	border-left: 4px solid var(--accent);
	break-after: avoid;
}

.tb-day__title {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
}

.tb-day__note {
	margin: 0 0 10px;
	padding: 8px 12px;
	border-radius: 8px;
	background: var(--surface);
	font-size: 13px;
}

.tb-leg {
	margin: 6px 0 6px 18px;
	padding-left: 10px;
	border-left: 2px dashed var(--border);
	font-size: 12px;
	color: var(--muted);
}

.tb-stop {
	border: 1px solid var(--border);
	border-radius: 10px;
	padding: 12px 14px;
	margin-bottom: 10px;
	break-inside: avoid;
}

.tb-stop__head {
	display: flex;
	align-items: center;
	gap: 10px;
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
	gap: 10px;
}

.tb-stop__note {
	margin-top: 8px;
	font-size: 13px;
}

.tb-photos {
	display: grid;
	grid-template-columns: repeat(4, minmax(0, 1fr));
	gap: 6px;
	margin-top: 10px;
}

.tb-photos img {
	display: block;
	width: 100%;
	aspect-ratio: 4 / 3;
	object-fit: cover;
	border-radius: 6px;
	background: var(--surface);
}

.tb-photos__more {
	margin: 6px 0 0;
	font-size: 12px;
	color: var(--muted);
}

.tb-facts {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 10px 16px;
	margin: 0;
}

.tb-facts__row {
	border: 1px solid var(--border);
	border-radius: 8px;
	padding: 8px 12px;
	background: var(--surface);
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
	font-size: 14px;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.tb-tags {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	list-style: none;
	margin: 8px 0 0;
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
	border-radius: 10px;
	padding: 12px;
	break-inside: avoid;
}

.tb-place-card--no-thumb {
	grid-template-columns: minmax(0, 1fr);
}

.tb-place-card__thumb {
	width: 112px;
	height: 84px;
	object-fit: cover;
	border-radius: 8px;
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
	margin-top: 28px;
	padding-top: 12px;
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

	.tb-checklist-grid,
	.tb-facts {
		grid-template-columns: 1fr;
	}

	.tb-photos {
		grid-template-columns: repeat(2, minmax(0, 1fr));
	}

	.tb-place-card {
		grid-template-columns: 1fr;
	}

	.tb-place-card__thumb {
		width: 100%;
		height: 150px;
	}
}

@media print {
	@page {
		margin: 13mm;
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

	.tb-pill,
	.tb-code,
	.tb-day__head,
	.tb-stop__num,
	.tb-table th {
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
	}
}
`
