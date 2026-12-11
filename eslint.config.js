// Configuration ESLint (format plat, ESLint 9+).
// Le frontend est en modules ES natifs, sans étape de compilation.
import js from '@eslint/js';
import globals from 'globals';

export default [
    {
        ignores: [
            'node_modules/**',
            'vendor/**',
            'dist/**',
            'stitch_stockmind_ai_design_system/**',
            'public/assets/js/vendor/**',
        ],
    },
    js.configs.recommended,
    {
        files: ['public/assets/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2022,
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.es2021,
                // Bibliothèque chargée localement par les vues qui dessinent
                // des graphiques (vendor/chart.umd.js).
                Chart: 'readonly',
            },
        },
        rules: {
            'no-unused-vars': ['warn', { argsIgnorePattern: '^_' }],
            'no-console': 'off',
            eqeqeq: ['warn', 'smart'],
        },
    },
];
