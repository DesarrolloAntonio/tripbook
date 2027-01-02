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
	--accent: #0c6e91;
	--accent-dark: #07445c;
	--accent-soft: #e6f4f9;
	--ink: #141c24;
	--muted: #52606d;
	--border: #dfe6ee;
	--surface: #f5f7fa;
	--card: #ffffff;
	--ok: #15803d;
	--warn: #b45309;
	--danger: #b91c1c;
}

* {
	box-sizing: border-box;
}

body {
	margin: 0;
	padding: 24px 16px 48px;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
	font-size: 14px;
	line-height: 1.5;
	color: var(--ink);
	background: #eef3f7;
}

.tb-dossier {
	max-width: 880px;
	margin: 0 auto;
	background: var(--card);
	border: 1px solid var(--border);
	border-radius: 16px;
	padding: 30px 34px;
	box-shadow: 0 10px 32px rgba(15, 23, 42, 0.07);
}

.tb-dossier--trip {
	padding: 0;
	overflow: hidden;
}

.tb-page-body {
	padding: 24px 36px;
}

.tb-cover {
	display: flex;
	flex-direction: column;
	padding: 32px 36px 26px;
	background: #ffffff;
	color: var(--ink);
	border-bottom: 1px solid var(--border);
}

.tb-cover__masthead {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	gap: 12px;
	padding-bottom: 10px;
	border-bottom: 2px solid var(--ink);
}

.tb-cover__brand-group {
	display: inline-flex;
	align-items: baseline;
	gap: 12px;
}

.tb-cover__brand {
	font-size: 18px;
	font-weight: 800;
	letter-spacing: -0.02em;
	color: var(--accent-dark);
}

.tb-cover__doc-label {
	padding-left: 12px;
	border-left: 1.5px solid var(--border);
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.12em;
	text-transform: uppercase;
	color: var(--muted);
}

.tb-cover__dates {
	font-size: 12px;
	font-weight: 700;
	letter-spacing: 0.06em;
	text-transform: uppercase;
	color: var(--muted);
}

.tb-cover__head {
	margin-top: 22px;
}

.tb-cover__title {
	margin: 0;
	font-size: 36px;
	line-height: 1.08;
	font-weight: 800;
	letter-spacing: -0.025em;
	color: var(--ink);
}

.tb-cover__lead {
	margin: 10px 0 0;
	font-size: 14.5px;
	line-height: 1.55;
	color: var(--muted);
}

.tb-cover__metrics {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 12px 0;
	margin-top: 18px;
	padding: 12px 0;
	border-top: 1px solid var(--border);
	border-bottom: 1px solid var(--border);
}

.tb-cover-metric {
	padding-right: 22px;
	margin-right: 22px;
	border-right: 1px solid var(--border);
}

.tb-cover-metric:last-child {
	padding-right: 0;
	margin-right: 0;
	border-right: none;
}

.tb-cover-metric__value {
	display: block;
	font-size: 18px;
	font-weight: 800;
	color: var(--accent-dark);
	line-height: 1.15;
}

.tb-cover-metric__label {
	display: block;
	margin-top: 2px;
	font-size: 10px;
	font-weight: 700;
	letter-spacing: 0.09em;
	text-transform: uppercase;
	color: var(--muted);
}

.tb-cover__photo-frame {
	margin: 18px 0 0;
	border-radius: 12px;
	overflow: hidden;
	border: 1px solid var(--border);
	background: var(--surface);
	height: 360px;
}

.tb-cover__photo {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.tb-cover__summary-box {
	margin-top: 18px;
	padding: 14px 18px;
	border-radius: 12px;
	background: #f7f9fb;
	border: 1px solid var(--border);
	display: grid;
	grid-template-columns: minmax(0, 1fr) 210px;
	gap: 18px;
	align-items: center;
}

.tb-cover__summary-box--no-svg {
	grid-template-columns: minmax(0, 1fr);
}

.tb-cover__index {
	min-width: 0;
}

.tb-cover__index-label {
	font-size: 10.5px;
	font-weight: 700;
	letter-spacing: 0.1em;
	text-transform: uppercase;
	color: var(--muted);
	margin-bottom: 8px;
}

.tb-cover__stages {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 5px;
}

.tb-cover__stage {
	display: flex;
	align-items: baseline;
	gap: 8px;
	font-size: 12.5px;
	line-height: 1.35;
}

.tb-cover__stage--more {
	color: var(--muted);
	font-style: italic;
	padding-left: 17px;
}

.tb-cover__stage-day {
	font-weight: 700;
	color: var(--ink);
	white-space: nowrap;
}

.tb-cover__stage-date {
	color: var(--muted);
	white-space: nowrap;
	font-size: 12px;
}

.tb-cover__stage-places {
	color: var(--ink);
	min-width: 0;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.tb-cover-route {
	padding: 10px 12px;
	border-radius: 10px;
	background: #ffffff;
	border: 1px solid var(--border);
	display: flex;
	flex-direction: column;
	gap: 6px;
}

.tb-cover-route__label {
	font-size: 10px;
	font-weight: 700;
	letter-spacing: 0.09em;
	text-transform: uppercase;
	color: var(--muted);
}

.tb-cover-route__svg {
	display: block;
	width: 100%;
	height: auto;
}

.tb-cover__colophon {
	margin-top: 14px;
	font-size: 11px;
	color: var(--muted);
	text-align: right;
}

.tb-section {
	margin-top: 22px;
}

.tb-section--first {
	margin-top: 0;
}

.tb-section__bar {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-bottom: 12px;
}

.tb-section__heading {
	margin: 0 0 12px;
	font-size: 18px;
	font-weight: 800;
	letter-spacing: -0.01em;
	color: var(--ink);
}

.tb-section__bar .tb-section__heading {
	margin-bottom: 0;
}

.tb-section__title {
	margin: 0 0 10px;
	padding-bottom: 5px;
	border-bottom: 1.5px solid var(--border);
	font-size: 16px;
	font-weight: 700;
	color: var(--accent-dark);
}

.tb-map-box {
	border: 1px solid var(--border);
	border-radius: 12px;
	overflow: hidden;
	background: var(--surface);
}

.tb-map-box img {
	display: block;
	width: 100%;
	max-height: 360px;
	object-fit: cover;
}

.tb-map-box--hero img {
	max-height: 430px;
}

.tb-map-legend {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 18px;
	margin-top: 10px;
	font-size: 12px;
	color: var(--muted);
}

.tb-map-legend__item {
	display: inline-flex;
	align-items: center;
	gap: 6px;
}

.tb-dot {
	display: inline-block;
	width: 9px;
	height: 9px;
	border-radius: 999px;
}

.tb-overview-table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
}

.tb-overview-table th {
	text-align: left;
	padding: 6px 10px;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--muted);
	border-bottom: 1px solid var(--border);
}

.tb-overview-table td {
	text-align: left;
	padding: 9px 10px;
	border-bottom: 1px solid #edf2f7;
	vertical-align: middle;
}

.tb-overview-table th.tb-num,
.tb-overview-table td.tb-num {
	text-align: right;
	white-space: nowrap;
	font-variant-numeric: tabular-nums;
}

.tb-overview-table td.tb-nowrap {
	white-space: nowrap;
}

.tb-overview-table td.tb-overview-places {
	color: var(--ink);
	font-weight: 500;
	overflow-wrap: break-word;
}

.tb-overview-table td.tb-overview-lodging,
.tb-overview-table td.tb-overview-cost {
	white-space: normal;
	overflow-wrap: break-word;
}

.tb-day-chip {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 28px;
	height: 22px;
	padding: 0 7px;
	border-radius: 5px;
	border: 1px solid var(--border);
	font-size: 11.5px;
	font-weight: 800;
	font-variant-numeric: tabular-nums;
}

.tb-booking-card {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 14px;
	padding: 11px 14px;
	border: 1px solid var(--border);
	border-radius: 10px;
	background: #ffffff;
}

.tb-booking-card__main {
	display: flex;
	align-items: flex-start;
	gap: 10px;
	min-width: 0;
	flex: 1 1 auto;
}

.tb-booking-card__info {
	min-width: 0;
}

.tb-booking-card__aside {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 5px;
	flex-shrink: 0;
	text-align: right;
}

.tb-booking-card__dates {
	font-size: 12px;
	color: var(--muted);
	white-space: nowrap;
}

.tb-day-chapter {
	margin-top: 28px;
}

.tb-day-chapter:first-child {
	margin-top: 0;
}

.tb-day-banner {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
}

.tb-day-banner__left {
	display: flex;
	align-items: center;
	gap: 12px;
}

.tb-day-numeral {
	font-size: 30px;
	font-weight: 800;
	line-height: 1;
	letter-spacing: -0.03em;
	font-variant-numeric: tabular-nums;
	color: var(--day-accent, var(--accent));
	padding-right: 14px;
	border-right: 2px solid var(--day-accent, var(--accent));
	flex-shrink: 0;
}

.tb-day-banner__titles {
	display: flex;
	flex-direction: column;
}

.tb-day-banner__date {
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	color: var(--muted);
}

.tb-day-banner__title {
	margin: 0;
	font-size: 20px;
	font-weight: 800;
	color: var(--ink);
	line-height: 1.15;
}

.tb-day-banner__stats {
	padding: 5px 12px;
	border-radius: 999px;
	background: var(--surface);
	border: 1px solid var(--border);
	font-size: 12px;
	font-weight: 600;
	color: var(--muted);
	white-space: nowrap;
}

.tb-day-rule {
	height: 2px;
	background: #edf2f7;
	margin: 10px 0 14px;
	border-radius: 999px;
}

.tb-day-rule__accent {
	display: block;
	width: 96px;
	height: 2px;
	border-radius: 999px;
	background: var(--day-accent, var(--accent));
}

.tb-day-mosaic {
	display: grid;
	gap: 8px;
	height: 205px;
	margin-bottom: 14px;
}

.tb-day-mosaic--1 {
	grid-template-columns: 1fr;
}

.tb-day-mosaic--2 {
	grid-template-columns: 1fr 1fr;
}

.tb-day-mosaic--3 {
	grid-template-columns: 2fr 1fr 1fr;
}

.tb-day-mosaic__tile {
	position: relative;
	margin: 0;
	width: 100%;
	height: 100%;
	border-radius: 10px;
	overflow: hidden;
	background: var(--surface);
}

.tb-day-mosaic__tile img {
	display: block;
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.tb-day-mosaic__cap {
	position: absolute;
	bottom: 8px;
	left: 8px;
	max-width: calc(100% - 16px);
	padding: 3px 10px;
	border-radius: 999px;
	background: rgba(15, 23, 42, 0.72);
	color: #ffffff;
	font-size: 11px;
	font-weight: 600;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.tb-day-booking {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	padding: 8px 13px;
	margin-bottom: 10px;
	border-radius: 10px;
	background: var(--day-soft, var(--surface));
	border: 1px solid var(--border);
	font-size: 13px;
}

.tb-day-booking__main {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 3px 10px;
	min-width: 0;
	flex: 1 1 auto;
}

.tb-day-booking__code {
	flex-shrink: 0;
	white-space: nowrap;
}

.tb-day-booking__kind {
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--day-accent, var(--accent));
}

.tb-day-booking__title {
	font-weight: 700;
	color: var(--ink);
}

.tb-day-booking__meta {
	color: var(--muted);
	font-size: 12px;
}

.tb-transfer-pill {
	display: inline-block;
	margin: 0 0 10px;
	padding: 3px 11px;
	border-radius: 999px;
	background: var(--surface);
	border: 1px solid var(--border);
	font-size: 12px;
	font-weight: 600;
	color: var(--muted);
}

.tb-timeline {
	display: flex;
	flex-direction: column;
}

.tb-timeline-leg {
	display: grid;
	grid-template-columns: 32px minmax(0, 1fr);
	align-items: center;
	gap: 12px;
	padding: 3px 0;
}

.tb-timeline-leg__dot {
	justify-self: center;
	width: 2px;
	height: 16px;
	background: var(--day-line, var(--border));
}

.tb-timeline-leg__text {
	font-size: 12px;
	color: var(--muted);
}

.tb-tl-item {
	display: grid;
	grid-template-columns: 32px minmax(0, 1fr);
	gap: 12px;
	padding-bottom: 10px;
}

.tb-tl-rail {
	position: relative;
	display: flex;
	justify-content: center;
}

.tb-tl-rail::after {
	content: "";
	position: absolute;
	top: 26px;
	bottom: -10px;
	width: 2px;
	background: var(--day-line, var(--border));
}

.tb-tl-item:last-child .tb-tl-rail::after {
	display: none;
}

.tb-tl-num {
	position: relative;
	z-index: 1;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 26px;
	height: 26px;
	margin-top: 10px;
	border-radius: 999px;
	background: #ffffff;
	border: 2px solid var(--day-accent, var(--accent));
	color: var(--day-accent, var(--accent));
	font-size: 11.5px;
	font-weight: 800;
	flex-shrink: 0;
}

.tb-tl-card {
	border: 1px solid var(--border);
	border-radius: 12px;
	padding: 12px 14px;
	background: #ffffff;
}

.tb-tl-card__head--thumb {
	display: grid;
	grid-template-columns: 84px minmax(0, 1fr);
	gap: 12px;
	align-items: start;
}

.tb-tl-thumb {
	display: block;
	width: 84px;
	height: 84px;
	object-fit: cover;
	border-radius: 9px;
	background: var(--surface);
}

.tb-tl-info {
	min-width: 0;
}

.tb-tl-title-row {
	display: flex;
	align-items: baseline;
	justify-content: space-between;
	gap: 10px;
}

.tb-tl-title {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
	color: var(--ink);
}

.tb-tl-photocount {
	font-size: 11.5px;
	font-weight: 600;
	color: var(--muted);
	white-space: nowrap;
}

.tb-tl-meta {
	margin-top: 4px;
	font-size: 12px;
	color: var(--muted);
	display: flex;
	flex-wrap: wrap;
	gap: 4px 10px;
}

.tb-tl-desc {
	margin-top: 5px;
	font-size: 13px;
	color: var(--ink);
}

.tb-tl-note {
	margin-top: 8px;
	padding: 7px 11px;
	border-radius: 8px;
	background: var(--surface);
	font-size: 13px;
}

.tb-day-note-card {
	margin-top: 10px;
	margin-left: 44px;
	padding: 10px 14px;
	border-radius: 8px;
	background: #faf8f4;
	border: 1px solid #e9e2d6;
	border-left: 3px solid var(--day-accent, var(--accent));
	font-size: 13px;
}

.tb-day-note-card__label {
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.06em;
	color: var(--day-accent, var(--accent));
	margin-bottom: 4px;
}

.tb-day-loose {
	margin-top: 10px;
	margin-left: 44px;
}

.tb-photo-rows {
	display: flex;
	flex-direction: column;
	gap: 6px;
	margin-top: 10px;
}

.tb-photo-row {
	display: grid;
	gap: 6px;
}

.tb-photo-row--1 {
	grid-template-columns: minmax(0, 50%);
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
	border-radius: 7px;
	background: var(--surface);
}

.tb-photos__more {
	margin: 5px 0 0;
	font-size: 12px;
	color: var(--muted);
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

.tb-pill--soft {
	color: var(--muted);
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

.tb-card {
	border: 1px solid var(--border);
	border-radius: 9px;
	padding: 11px 14px;
	background: var(--card);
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
	background: var(--surface);
	border: 1px solid var(--border);
	color: var(--ink);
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
	gap: 6px;
}

.tb-checklist-item {
	display: flex;
	align-items: flex-start;
	gap: 8px;
	font-size: 13px;
	line-height: 1.35;
}

.tb-checklist-item--checked .tb-check-text {
	color: var(--muted);
	text-decoration: line-through;
}

.tb-check-box {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 15px;
	height: 15px;
	margin-top: 1px;
	border-radius: 3.5px;
	border: 1.5px solid #9aa5b1;
	background: #ffffff;
	color: #ffffff;
	font-size: 10px;
	font-weight: 800;
	line-height: 1;
	flex-shrink: 0;
}

.tb-check-box--done {
	background: var(--accent);
	border-color: var(--accent);
}

.tb-check-text {
	min-width: 0;
	flex: 1 1 auto;
}

.tb-stop__note {
	margin-top: 7px;
	font-size: 13px;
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
	margin-top: 18px;
	padding-top: 10px;
	border-top: 1px solid var(--border);
	font-size: 12px;
	color: var(--muted);
	display: flex;
	justify-content: space-between;
	flex-wrap: wrap;
	gap: 8px;
}

.tb-footer--centered {
	justify-content: center;
	border-top: none;
}

@media (max-width: 640px) {
	body {
		padding: 10px 8px 28px;
	}

	.tb-dossier {
		padding: 18px 16px;
		border-radius: 12px;
	}

	.tb-dossier--trip {
		padding: 0;
	}

	.tb-page-body {
		padding: 16px;
	}

	.tb-cover {
		padding: 20px 18px;
	}

	.tb-cover__title {
		font-size: 26px;
	}

	.tb-cover__photo-frame {
		height: 220px;
	}

	.tb-cover__summary-box {
		grid-template-columns: 1fr;
	}

	.tb-cover-route {
		max-width: 220px;
	}

	.tb-day-mosaic {
		height: 150px;
	}

	.tb-day-mosaic--3 {
		grid-template-columns: 1fr 1fr;
	}

	.tb-tl-card__head--thumb {
		grid-template-columns: 64px minmax(0, 1fr);
	}

	.tb-tl-thumb {
		width: 64px;
		height: 64px;
	}

	.tb-booking-card {
		flex-direction: column;
	}

	.tb-booking-card__aside {
		align-items: flex-start;
		text-align: left;
	}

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

	.tb-place-card__thumb {
		width: 100%;
		height: 150px;
	}
}

@media print {
	@page {
		size: a4;
		margin: 16mm;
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

	.tb-page-body {
		padding: 0;
	}

	.tb-cover {
		padding: 0;
		border-bottom: none;
		min-height: 263mm;
		max-height: 264mm;
		break-after: page;
	}

	.tb-cover__photo-frame {
		position: relative;
		flex: 1 1 auto;
		min-height: 82mm;
		max-height: 128mm;
		height: auto;
	}

	.tb-cover__photo {
		position: absolute;
		inset: 0;
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	.tb-cover__colophon {
		margin-top: auto;
	}

	.tb-day-chapter--break {
		break-before: page;
		margin-top: 0;
	}

	.tb-tl-item--keep,
	.tb-tl-card--keep {
		break-inside: avoid;
	}

	.tb-cover__summary-box,
	.tb-cover-route,
	.tb-check-box,
	.tb-day-numeral,
	.tb-day-chip,
	.tb-day-rule,
	.tb-day-rule__accent,
	.tb-day-mosaic__cap,
	.tb-day-booking,
	.tb-tl-num,
	.tb-tl-rail::after,
	.tb-tl-note,
	.tb-day-note-card,
	.tb-dot,
	.tb-stat,
	.tb-callout,
	.tb-notice,
	.tb-pill,
	.tb-code,
	.tb-budget-bar,
	.tb-budget-bar__fill,
	.tb-facts__row,
	.tb-table th {
		-webkit-print-color-adjust: exact;
		print-color-adjust: exact;
	}
}
`
