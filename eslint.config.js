'use strict';

const { defineConfig, globalIgnores } = require( 'eslint/config' );
const globals = require( 'globals' );
const wikimedia = require( 'eslint-config-wikimedia/flat' );

// Directories with their own config, which other configs don't apply to.
// These were directories with `"root": true` in .eslintrc.json.
const rootDirs = {
	modules: [ 'modules/**' ],
	tests: [ 'tests/jasmine/**' ]
};

module.exports = defineConfig( [
	globalIgnores( [
		// Build
		'vendor/',
		'tests/coverage/',

		// Cypress tests in TypeScript
		'cypress.config.ts',
		'cypress/**/*.ts',

		// Language files written automatically by TranslateWiki
		'**/i18n/**/*.json',
		'!**/i18n/**/en.json',
		'!**/i18n/**/qqq.json'
	] ),

	// Gruntfile.js, etc.
	{
		ignores: Object.values( rootDirs ).flat(),
		extends: [ wikimedia( 'server' ) ]
	},

	// Code which runs in MediaWiki, and its tests
	{
		files: [ ...rootDirs.modules, ...rootDirs.tests ],
		extends: [ wikimedia( 'client', 'mediawiki' ) ],
		languageOptions: {
			globals: {
				// From `env: { jquery: true }`
				...globals.jquery,
				mediaWiki: 'readonly',
				wikibase: 'readonly'
			}
		},
		rules: {
			'max-len': 'off',
			'no-underscore-dangle': 'off'
		}
	},

	// Jasmine tests, which run in Node.js
	{
		files: rootDirs.tests,
		languageOptions: {
			globals: {
				// From `env: { node: true, jasmine: true }`
				...globals.node,
				...globals.jasmine
			}
		},
		rules: {
			'compat/compat': 'off'
		}
	}
] );
