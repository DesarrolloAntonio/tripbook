/*!
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import ts from 'typescript'
import { describe, expect, it } from 'vitest'

interface OpenApiSchema {
	$ref?: string
	allOf?: OpenApiSchema[]
	type?: string
	nullable?: boolean
	enum?: string[]
	required?: string[]
	properties?: Record<string, OpenApiSchema>
	items?: OpenApiSchema
	additionalProperties?: boolean | OpenApiSchema
}

interface OpenApiDocument {
	components: {
		schemas: Record<string, OpenApiSchema>
	}
}

/**
 * Every REST schema in `openapi.json` that mirrors a frontend type in `src/api/types.ts`.
 * Any new schema added to `openapi.json` must be mapped here or explicitly listed in
 * `SERVER_ONLY_SCHEMAS`, so frontend and backend shapes cannot silently drift apart.
 */
const SCHEMA_TO_TS: Record<string, string> = {
	Autofill: 'Autofill',
	AutofillDraft: 'AutofillDraft',
	AutofillSource: 'AutofillSource',
	AutofillStarted: 'AutofillStarted',
	Booking: 'TripBooking',
	BookingAttachment: 'BookingAttachment',
	ChecklistApplyResult: 'ChecklistApplyResult',
	ChecklistItem: 'ChecklistItem',
	ChecklistTemplate: 'ChecklistTemplate',
	ChecklistTemplateItem: 'ChecklistTemplateItem',
	CreatedStop: 'CreatedStop',
	Deleted: 'Deleted',
	Error: 'ErrorBody',
	Expense: 'TripExpense',
	GeocodeResult: 'GeocodeResult',
	ImmichAlbum: 'ImmichAlbum',
	ImmichStatus: 'ImmichStatus',
	PhotoSuggestion: 'PhotoSuggestion',
	PlaceImportCandidate: 'PlaceImportCandidate',
	PlaceImportPreview: 'PlaceImportPreview',
	PlaceImportResult: 'PlaceImportResult',
	PlaceListItem: 'PlaceSummary',
	PlaceTravel: 'PlaceTravel',
	PlaceVisit: 'PlaceVisit',
	RouteLeg: 'RouteLeg',
	RouteSegment: 'RouteSegment',
	Stats: 'Stats',
	StopNaming: 'StopNaming',
	StopPlace: 'StopPlace',
	SyncCategory: 'Category',
	SyncCollection: 'Collection',
	SyncMembership: 'Membership',
	SyncPhoto: 'Photo',
	SyncPlace: 'Place',
	SyncSettings: 'Settings',
	SyncStop: 'Stop',
	SyncTrip: 'Trip',
	SyncTripPhoto: 'TripPhoto',
	TagCount: 'TagCount',
	Trip: 'TripSummary',
	TripDetails: 'TripDetails',
	TripFolderSync: 'TripFolderSync',
	TripGpxImport: 'TripGpxImport',
	TripGpxPreview: 'TripGpxPreview',
	TripImmichSync: 'TripImmichSync',
	TripImport: 'TripPhotoImport',
	TripPhotoFile: 'TripPhotoFile',
	TripPhotoRefresh: 'TripPhotoRefresh',
	TripPhotosMarkedSynced: 'TripPhotosMarkedSynced',
	TripPlaces: 'TripPlaces',
	TripRoute: 'TripRoute',
	TripShare: 'TripShare',
	TripStatItem: 'TripStatItem',
	TripsMapEntry: 'TripsMapEntry',
	TripsMapPoint: 'TripsMapPoint',
	TripsStats: 'TripsStats',
}

/** OpenAPI schemas that are not mirrored as named types in `src/api/types.ts`. */
const SERVER_ONLY_SCHEMAS = new Set([
	'Capabilities',
	'OCSMeta',
	'SyncFieldValue',
	'SyncMutation',
	'SyncMutationResult',
	'SyncPullPage',
	'SyncPushResponse',
	'SyncTravel',
	'SyncValidationErrors',
	'TagRewrite',
])

const repoRoot = resolve(import.meta.dirname, '../../..')
const openapi = JSON.parse(readFileSync(resolve(repoRoot, 'openapi.json'), 'utf8')) as OpenApiDocument
const typesPath = resolve(repoRoot, 'src/api/types.ts')

const program = ts.createProgram([typesPath], {
	target: ts.ScriptTarget.ESNext,
	module: ts.ModuleKind.ESNext,
	moduleResolution: ts.ModuleResolutionKind.Bundler,
	strict: true,
	noEmit: true,
})
const checker = program.getTypeChecker()
const sourceFile = program.getSourceFile(typesPath)

function getExportedTsType(name: string): ts.Type {
	if (!sourceFile) {
		throw new Error(`Could not load ${typesPath}`)
	}
	const moduleSymbol = checker.getSymbolAtLocation(sourceFile)
	const exported = moduleSymbol ? checker.getExportsOfModule(moduleSymbol) : []
	const sym = exported.find((s) => s.getName() === name)
	if (!sym) {
		throw new Error(`Exported type ${name} not found in src/api/types.ts`)
	}
	return checker.getDeclaredTypeOfSymbol(sym)
}

function resolveRef(schema: OpenApiSchema): OpenApiSchema {
	if (!schema.$ref) {
		return schema
	}
	const prefix = '#/components/schemas/'
	if (!schema.$ref.startsWith(prefix)) {
		throw new Error(`Unsupported $ref: ${schema.$ref}`)
	}
	const targetName = schema.$ref.slice(prefix.length)
	const target = openapi.components.schemas[targetName]
	if (!target) {
		throw new Error(`Unknown schema ref: ${targetName}`)
	}
	return resolveRef(target)
}

function flattenObjectSchema(schema: OpenApiSchema): {
	properties: Record<string, OpenApiSchema>
	required: Set<string>
} {
	const resolved = resolveRef(schema)
	const properties: Record<string, OpenApiSchema> = {}
	const required = new Set<string>()
	if (resolved.allOf) {
		for (const part of resolved.allOf) {
			const flat = flattenObjectSchema(part)
			Object.assign(properties, flat.properties)
			for (const r of flat.required) {
				required.add(r)
			}
		}
	}
	if (resolved.properties) {
		Object.assign(properties, resolved.properties)
	}
	if (resolved.required) {
		for (const r of resolved.required) {
			required.add(r)
		}
	}
	return { properties, required }
}

function splitNullable(type: ts.Type): { nullable: boolean, nonNull: ts.Type } {
	const parts = type.isUnion() ? type.types : [type]
	const nonNullParts = parts.filter((t) => !(t.flags & ts.TypeFlags.Null) && !(t.flags & ts.TypeFlags.Undefined))
	const nullable = parts.some((t) => Boolean(t.flags & ts.TypeFlags.Null))
	if (nonNullParts.length === 1) {
		return { nullable, nonNull: nonNullParts[0]! }
	}
	return { nullable, nonNull: checker.getNonNullableType(type) }
}

function isStringLike(type: ts.Type): boolean {
	if (type.flags & (ts.TypeFlags.String | ts.TypeFlags.StringLiteral)) {
		return true
	}
	return type.isUnion() && type.types.length > 0 && type.types.every(isStringLike)
}

function isNumberLike(type: ts.Type): boolean {
	if (type.flags & (ts.TypeFlags.Number | ts.TypeFlags.NumberLiteral)) {
		return true
	}
	return type.isUnion() && type.types.length > 0 && type.types.every(isNumberLike)
}

function isBooleanLike(type: ts.Type): boolean {
	if (type.flags & (ts.TypeFlags.Boolean | ts.TypeFlags.BooleanLiteral)) {
		return true
	}
	return type.isUnion() && type.types.length > 0 && type.types.every(isBooleanLike)
}

function stringLiteralValues(type: ts.Type): string[] | null {
	const parts = type.isUnion() ? type.types : [type]
	const values: string[] = []
	for (const part of parts) {
		if (!part.isStringLiteral()) {
			return null
		}
		values.push(part.value)
	}
	return values
}

function collectMismatches(schema: OpenApiSchema, tsType: ts.Type, path: string, errors: string[]): void {
	const resolved = resolveRef(schema)
	const { nullable: tsNullable, nonNull } = splitNullable(tsType)
	const oaNullable = Boolean(resolved.nullable)

	if (oaNullable !== tsNullable) {
		errors.push(`${path}: nullability mismatch (OpenAPI nullable=${oaNullable}, TS=${checker.typeToString(tsType)})`)
	}

	if (resolved.allOf || resolved.properties) {
		const { properties: oaProps, required: oaRequired } = flattenObjectSchema(resolved)
		const tsProps = new Map(checker.getPropertiesOfType(nonNull).map((sym) => [sym.getName(), sym]))

		for (const key of Object.keys(oaProps)) {
			if (!tsProps.has(key)) {
				errors.push(`${path}.${key}: present in OpenAPI but missing in TypeScript`)
			}
		}
		for (const key of tsProps.keys()) {
			if (!(key in oaProps)) {
				errors.push(`${path}.${key}: present in TypeScript but missing in OpenAPI`)
			}
		}

		for (const [key, propSchema] of Object.entries(oaProps)) {
			const sym = tsProps.get(key)
			if (!sym) {
				continue
			}
			const tsOptional = Boolean(sym.flags & ts.SymbolFlags.Optional)
			const oaOptional = !oaRequired.has(key)
			if (oaOptional !== tsOptional) {
				errors.push(`${path}.${key}: optionality mismatch (OpenAPI required=${!oaOptional}, TS optional=${tsOptional})`)
			}
			const propType = checker.getTypeOfSymbol(sym)
			collectMismatches(propSchema, propType, `${path}.${key}`, errors)
		}
		return
	}

	if (resolved.type === 'object' && resolved.additionalProperties && typeof resolved.additionalProperties === 'object') {
		const indexType = checker.getIndexTypeOfType(nonNull, ts.IndexKind.String)
		if (indexType) {
			collectMismatches(resolved.additionalProperties, indexType, `${path}[string]`, errors)
			return
		}
		// Partial<Record<UnionKey, V>> has explicit optional properties instead of a string index signature.
		const props = checker.getPropertiesOfType(nonNull)
		if (props.length === 0) {
			errors.push(`${path}: expected record/map type, got ${checker.typeToString(nonNull)}`)
			return
		}
		for (const prop of props) {
			collectMismatches(resolved.additionalProperties, checker.getTypeOfSymbol(prop), `${path}.${prop.getName()}`, errors)
		}
		return
	}

	if (resolved.type === 'array' && resolved.items) {
		if (checker.isTupleType(nonNull)) {
			const typeArgs = checker.getTypeArguments(nonNull as ts.TypeReference)
			for (let i = 0; i < typeArgs.length; i++) {
				collectMismatches(resolved.items, typeArgs[i]!, `${path}[${i}]`, errors)
			}
			return
		}
		if (checker.isArrayType(nonNull)) {
			const elem = checker.getTypeArguments(nonNull as ts.TypeReference)[0]
			if (elem) {
				collectMismatches(resolved.items, elem, `${path}[]`, errors)
			}
			return
		}
		errors.push(`${path}: expected array type, got ${checker.typeToString(nonNull)}`)
		return
	}

	if (resolved.type === 'string') {
		if (!isStringLike(nonNull)) {
			errors.push(`${path}: expected string, got ${checker.typeToString(nonNull)}`)
			return
		}
		if (resolved.enum) {
			const tsValues = stringLiteralValues(nonNull)
			if (tsValues !== null) {
				const oaSet = [...resolved.enum].sort()
				const tsSet = [...tsValues].sort()
				if (JSON.stringify(oaSet) !== JSON.stringify(tsSet)) {
					errors.push(`${path}: enum mismatch (OpenAPI=${JSON.stringify(oaSet)}, TS=${JSON.stringify(tsSet)})`)
				}
			}
		}
		return
	}

	if (resolved.type === 'integer' || resolved.type === 'number') {
		if (!isNumberLike(nonNull)) {
			errors.push(`${path}: expected number, got ${checker.typeToString(nonNull)}`)
		}
		return
	}

	if (resolved.type === 'boolean') {
		if (!isBooleanLike(nonNull)) {
			errors.push(`${path}: expected boolean, got ${checker.typeToString(nonNull)}`)
		}
		return
	}

	errors.push(`${path}: unhandled OpenAPI schema ${JSON.stringify(resolved)}`)
}

describe('OpenAPI ↔ src/api/types.ts contract', () => {
	it('accounts for every schema defined in openapi.json', () => {
		const allSchemas = Object.keys(openapi.components.schemas).sort()
		const accounted = new Set([...Object.keys(SCHEMA_TO_TS), ...SERVER_ONLY_SCHEMAS])
		const unaccounted = allSchemas.filter((name) => !accounted.has(name))
		expect(unaccounted).toEqual([])

		const stale = [...accounted].filter((name) => !(name in openapi.components.schemas))
		expect(stale).toEqual([])
	})

	it.each(Object.entries(SCHEMA_TO_TS))(
		'matches OpenAPI schema %s with TypeScript type %s',
		(schemaName, tsTypeName) => {
			const schema = openapi.components.schemas[schemaName]
			expect(schema).toBeDefined()
			const tsType = getExportedTsType(tsTypeName)
			const errors: string[] = []
			collectMismatches(schema!, tsType, `${schemaName} <-> ${tsTypeName}`, errors)
			expect(errors).toEqual([])
		},
	)
})
