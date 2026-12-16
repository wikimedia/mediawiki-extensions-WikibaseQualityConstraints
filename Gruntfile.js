'use strict';

module.exports = function ( grunt ) {
	const conf = grunt.file.readJSON( 'extension.json' );

	grunt.loadNpmTasks( 'grunt-eslint' );
	grunt.loadNpmTasks( 'grunt-banana-checker' );
	grunt.loadNpmTasks( 'grunt-jasmine-nodejs' );
	grunt.loadNpmTasks( 'grunt-stylelint' );

	require( 'module-alias/register' );

	grunt.initConfig( {
		eslint: {
			options: {
				cache: true
			},
			all: [ '.' ]
		},
		banana: Object.assign(
			conf.MessagesDirs,
			{
				options: {
					disallowDuplicateTranslations: false,
					disallowUnusedTranslations: false,
					requireLowerCase: 'initial'
				}
			}
		),
		stylelint: {
			options: {
				cache: true
			},
			all: [
				'**/*.css',
				'**/*.less',
				'!tests/coverage/**',
				'!node_modules/**',
				'!vendor/**'
			]
		},
		// The grunt-jasmine-nodejs task requires this name.
		// eslint-disable-next-line camelcase
		jasmine_nodejs: {
			all: {
				options: {
					random: true
				},
				specs: [
					'tests/jasmine/**/*.spec.js'
				]
			}
		}
	} );

	grunt.registerTask( 'test', [ 'eslint', 'banana', 'jasmine_nodejs', 'stylelint' ] );
	grunt.registerTask( 'default', 'test' );
};
