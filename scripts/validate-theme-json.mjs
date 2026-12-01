/**
 * Offline structural validator for Atlas theme.json files (parent, styles, child themes).
 *
 * Ensures JSON syntax, WordPress theme.json v3 schema URL/version, allowed top-level
 * keys, declared templateParts files exist on disk, and required templates exist.
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath( import.meta.url );
const __dirname = path.dirname( __filename );
const REPO_ROOT = path.resolve( __dirname, '..' );
const ALLOWED_TOP_KEYS = new Set( [
	'$schema',
	'$id',
	'version',
	'title',
	'description',
	'slug',
	'settings',
	'styles',
	'customTemplates',
	'templateParts',
	'patterns',
] );

const errors = [];

/**
 * Verify that $schema points to an official HTTPS WordPress theme.json schema.
 *
 * @param {unknown} value Raw $schema field value.
 * @return {boolean} True when the schema URL matches https://schemas.wp.org/.../theme.json.
 */
function isValidThemeSchemaUrl( value ) {
	if ( typeof value !== 'string' ) {
		return false;
	}
	try {
		const url = new URL( value );
		return (
			url.protocol === 'https:' &&
			url.hostname === 'schemas.wp.org' &&
			url.pathname.endsWith( '/theme.json' )
		);
	} catch {
		return false;
	}
}

function checkFile( relPath, { isParent = false } = {} ) {
	const fullPath = path.join( REPO_ROOT, relPath );
	if ( ! fs.existsSync( fullPath ) ) {
		errors.push( `${ relPath }: file not found` );
		return;
	}

	let parsed;
	try {
		parsed = JSON.parse( fs.readFileSync( fullPath, 'utf8' ) );
	} catch ( err ) {
		errors.push( `${ relPath }: invalid JSON (${ err.message })` );
		return;
	}

	if ( typeof parsed !== 'object' || parsed === null || Array.isArray( parsed ) ) {
		errors.push( `${ relPath }: root value must be an object` );
		return;
	}

	if ( parsed.version !== 3 ) {
		errors.push( `${ relPath }: expected version 3, got ${ String( parsed.version ) }` );
	}

	if ( ! isValidThemeSchemaUrl( parsed.$schema ) ) {
		errors.push( `${ relPath }: missing or unexpected $schema (${ String( parsed.$schema ) })` );
	}

	for ( const key of Object.keys( parsed ) ) {
		if ( ! ALLOWED_TOP_KEYS.has( key ) ) {
			errors.push( `${ relPath }: unsupported top-level key "${ key }"` );
		}
	}

	if ( isParent ) {
		if ( ! fs.existsSync( path.join( REPO_ROOT, 'theme/templates/index.html' ) ) ) {
			errors.push( 'theme/templates/index.html: required FSE fallback template is missing' );
		}
		if ( ! Array.isArray( parsed.settings?.color?.palette ) || parsed.settings.color.palette.length === 0 ) {
			errors.push( `${ relPath }: settings.color.palette must be a non-empty array` );
		}
		if ( Array.isArray( parsed.templateParts ) ) {
			for ( const part of parsed.templateParts ) {
				if ( ! part || typeof part.name !== 'string' || ! part.name ) {
					errors.push( `${ relPath }: templateParts entry missing valid "name"` );
					continue;
				}
				const partPath = path.join( REPO_ROOT, 'theme/parts', `${ part.name }.html` );
				if ( ! fs.existsSync( partPath ) ) {
					errors.push( `${ relPath }: templatePart "${ part.name }" missing file theme/parts/${ part.name }.html` );
				}
			}
		}
	}
}

checkFile( 'theme/theme.json', { isParent: true } );

const stylesDir = path.join( REPO_ROOT, 'theme/styles' );
if ( fs.existsSync( stylesDir ) ) {
	for ( const entry of fs.readdirSync( stylesDir ) ) {
		if ( entry.endsWith( '.json' ) ) {
			checkFile( path.join( 'theme/styles', entry ) );
		}
	}
}

const childThemesDir = path.join( REPO_ROOT, 'child-themes' );
if ( fs.existsSync( childThemesDir ) ) {
	for ( const entry of fs.readdirSync( childThemesDir, { withFileTypes: true } ) ) {
		if ( entry.isDirectory() ) {
			const childThemeJson = path.join( 'child-themes', entry.name, 'theme.json' );
			if ( fs.existsSync( path.join( REPO_ROOT, childThemeJson ) ) ) {
				checkFile( childThemeJson );
			}
		}
	}
}

if ( errors.length > 0 ) {
	// eslint-disable-next-line no-console
	console.error( 'theme.json validation failed:\n- ' + errors.join( '\n- ' ) );
	process.exit( 1 );
}

// eslint-disable-next-line no-console
console.log( 'theme.json validation passed.' );
