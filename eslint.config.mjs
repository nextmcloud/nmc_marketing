import js from '@eslint/js'
import globals from 'globals'

export default [
	{
		ignores: [
			'js/**',
			'vendor/**',
			'node_modules/**',
			'coverage/**',
			'build/**',
		],
	},
	js.configs.recommended,
	{
		files: ['src/**/*.{js,mjs}'],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'module',
			globals: globals.browser,
		},
	},
	{
		files: ['tests/js/**/*.mjs'],
		languageOptions: {
			ecmaVersion: 'latest',
			sourceType: 'module',
			globals: globals.node,
		},
	},
	{
		rules: {
			'no-var': 'error',
			'prefer-const': 'error',
			'eqeqeq': ['error', 'always'],
		},
	},
]
