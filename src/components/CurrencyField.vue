<!--
  - SPDX-FileCopyrightText: 2026 Tripbook contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { t } from '../l10n.ts'

interface CurrencyOption {
	code: string
	label: string
}

const currency = defineModel<string>({ required: true })

const props = defineProps<{
	compact?: boolean
}>()

const CUSTOM_VALUE = '__custom__'

const CURRENCY_OPTIONS: CurrencyOption[] = [
	{ code: 'EUR', label: 'EUR (€)' },
	{ code: 'USD', label: 'USD ($)' },
	{ code: 'GBP', label: 'GBP (£)' },
	{ code: 'CHF', label: 'CHF' },
	{ code: 'JPY', label: 'JPY (¥)' },
	{ code: 'CAD', label: 'CAD ($)' },
	{ code: 'AUD', label: 'AUD ($)' },
	{ code: 'MXN', label: 'MXN ($)' },
	{ code: 'BRL', label: 'BRL (R$)' },
	{ code: 'NOK', label: 'NOK' },
	{ code: 'SEK', label: 'SEK' },
	{ code: 'DKK', label: 'DKK' },
	{ code: 'ISK', label: 'ISK' },
	{ code: 'PLN', label: 'PLN' },
	{ code: 'CZK', label: 'CZK' },
	{ code: 'HUF', label: 'HUF' },
	{ code: 'RON', label: 'RON' },
	{ code: 'MAD', label: 'MAD' },
	{ code: 'TRY', label: 'TRY (₺)' },
	{ code: 'AED', label: 'AED' },
	{ code: 'THB', label: 'THB (฿)' },
	{ code: 'VND', label: 'VND (₫)' },
	{ code: 'IDR', label: 'IDR' },
	{ code: 'KRW', label: 'KRW (₩)' },
	{ code: 'CNY', label: 'CNY (¥)' },
	{ code: 'INR', label: 'INR (₹)' },
	{ code: 'ARS', label: 'ARS' },
	{ code: 'CLP', label: 'CLP' },
	{ code: 'COP', label: 'COP' },
	{ code: 'PEN', label: 'PEN' },
	{ code: 'NZD', label: 'NZD ($)' },
	{ code: 'ZAR', label: 'ZAR' },
]

const KNOWN_CODES = new Set(CURRENCY_OPTIONS.map((opt) => opt.code))

const customMode = ref(false)
const customInput = ref<HTMLInputElement | null>(null)

const normalized = computed(() => currency.value.trim().toUpperCase())
const showCustomInput = computed(() => customMode.value || (normalized.value !== '' && !KNOWN_CODES.has(normalized.value)))

const selectValue = computed({
	get: () => showCustomInput.value ? CUSTOM_VALUE : (KNOWN_CODES.has(normalized.value) ? normalized.value : CUSTOM_VALUE),
	set: (value: string) => {
		if (value === CUSTOM_VALUE) {
			customMode.value = true
			if (KNOWN_CODES.has(normalized.value)) {
				currency.value = ''
			}
			void nextTick(() => customInput.value?.focus())
		} else {
			customMode.value = false
			currency.value = value
		}
	},
})

watch(normalized, (code) => {
	if (KNOWN_CODES.has(code) && document.activeElement !== customInput.value) {
		customMode.value = false
	}
})
</script>

<template>
	<div class="currency-field" :class="{ 'currency-field--compact': props.compact }">
		<select
			v-model="selectValue"
			class="currency-field__select"
			:aria-label="t('tripbook', 'Currency')">
			<option v-for="opt in CURRENCY_OPTIONS" :key="opt.code" :value="opt.code">
				{{ opt.label }}
			</option>
			<option :value="CUSTOM_VALUE">
				{{ t('tripbook', 'Other…') }}
			</option>
		</select>
		<input
			v-if="showCustomInput"
			ref="customInput"
			v-model="currency"
			type="text"
			maxlength="3"
			class="currency-field__input"
			:aria-label="t('tripbook', 'Currency code')"
			placeholder="ISO"
			required>
	</div>
</template>

<style scoped lang="scss">
.currency-field {
	display: flex;
	gap: var(--default-grid-baseline);

	&__select,
	&__input {
		height: 44px;
		padding: 0 calc(var(--default-grid-baseline) * 1.5);
		border: 2px solid var(--color-border-dark);
		border-radius: var(--border-radius-large);
		background: var(--color-main-background);
		color: var(--color-main-text);
		font: inherit;
	}

	&__select {
		flex: 1 1 auto;
		min-width: 108px;
	}

	&__input {
		width: 72px;
		text-transform: uppercase;
	}

	&--compact {
		.currency-field__select,
		.currency-field__input {
			height: 36px;
			border-width: 1px;
		}
	}
}
</style>
