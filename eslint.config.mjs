/**
 * ESLint config: the `@wordpress/scripts` defaults, for plain ES5 scripts
 * that run without a build step and use the `wp.*` globals.
 */
import wpScriptsConfig from '@wordpress/scripts/config/eslint.config.cjs';
import globals from 'globals';

export default [
	{
		ignores: [ 'artifacts/**', 'build-zip/**', 'coverage/**' ],
	},
	...wpScriptsConfig,
	{
		files: [ 'blocks/**/*.js', 'assets/**/*.js' ],
		languageOptions: {
			globals: {
				...globals.browser,
				wp: 'readonly',
				translationLookupAdmin: 'readonly',
				translationLookupEditor: 'readonly',
			},
		},
		rules: {
			// ES5: no build step turns let, const or shorthands into var.
			'no-var': 'off',
			'object-shorthand': 'off',
			'prefer-const': 'off',
		},
	},
	{
		files: [
			'tests/**/*.js',
			'design/**/*.js',
			'*.config.js',
			'*.config.mjs',
		],
		languageOptions: {
			globals: {
				...globals.node,
			},
		},
	},
];
