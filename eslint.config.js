/**
 * ESLint configuration: WordPress JavaScript coding standards for the plugin's own scripts.
 *
 * The WordPress "recommended" configuration includes Prettier (a dependency of
 * `@wordpress/eslint-plugin`), so `eslint --fix` also applies the WordPress format.
 * Third-party code in assets/vendor/ and the esbuild bundles (*.min.js) are not checked.
 */

'use strict';

const globals = require('globals');
const wordpress = require('@wordpress/eslint-plugin');

module.exports = [
	{
		ignores: ['assets/vendor/**', '**/*.min.js'],
	},
	...wordpress.configs.recommended,
	{
		files: ['assets/**/*.js'],
		languageOptions: {
			// ES2019 for optional catch binding; esbuild lowers it for the es2017 bundle.
			ecmaVersion: 2019,
			sourceType: 'script',
			globals: {
				...globals.browser,
				jQuery: 'readonly',
			},
		},
	},
];
