import globals from 'globals';
import js from '@eslint/js';
import pluginVue from 'eslint-plugin-vue';

export default [
    {
        ignores: ['resources/assets/js/annotations/vendor/*'],
    },
    js.configs.recommended,
    ...pluginVue.configs['flat/essential'],
    {
        files: ['**/*.js', '**/*.vue'],
        languageOptions: {
            ecmaVersion: 2020,
            sourceType: 'module',
            globals: {
                ...globals.browser,
                ...globals.es2020,
                biigle: 'readonly',
                defineProps: 'readonly',
            },
        },
        rules: {
            'no-prototype-builtins': 'off',
            'no-console': ['error', {allow: ['warn', 'error']}],
            'vue/require-v-for-key': 'off',
            'vue/multi-word-component-names': 'off',
        },
    },
];
