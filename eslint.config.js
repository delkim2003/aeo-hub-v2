/**
 * @file
 * ESLint (Flat Config) fuer die Custom-JS unter web/modules|themes/custom.
 *
 * Bewusst ohne externe Config-Pakete (auch ohne @eslint/js und globals):
 * Regeln und Globals stehen hier ausgeschrieben. Aufruf: npm run lint:js
 */

'use strict';

const readonly = (names) => Object.fromEntries(names.map((name) => [name, 'readonly']));

// Fehlerklassen (entspricht im Kern eslint:recommended).
const errorRules = Object.fromEntries([
  'constructor-super', 'for-direction', 'getter-return', 'no-async-promise-executor',
  'no-case-declarations', 'no-class-assign', 'no-compare-neg-zero', 'no-cond-assign',
  'no-const-assign', 'no-constant-binary-expression', 'no-constant-condition',
  'no-control-regex', 'no-debugger', 'no-delete-var', 'no-dupe-args',
  'no-dupe-class-members', 'no-dupe-else-if', 'no-dupe-keys', 'no-duplicate-case',
  'no-empty-character-class', 'no-empty-pattern', 'no-empty-static-block',
  'no-ex-assign', 'no-extra-boolean-cast', 'no-fallthrough', 'no-func-assign',
  'no-global-assign', 'no-import-assign', 'no-invalid-regexp',
  'no-irregular-whitespace', 'no-loss-of-precision', 'no-misleading-character-class',
  'no-new-native-nonconstructor', 'no-nonoctal-decimal-escape', 'no-obj-calls',
  'no-octal', 'no-prototype-builtins', 'no-redeclare', 'no-regex-spaces',
  'no-self-assign', 'no-setter-return', 'no-shadow-restricted-names',
  'no-sparse-arrays', 'no-this-before-super', 'no-undef', 'no-unexpected-multiline',
  'no-unreachable', 'no-unsafe-finally', 'no-unsafe-negation',
  'no-unsafe-optional-chaining', 'no-unused-labels', 'no-unused-private-class-members',
  'no-useless-backreference', 'no-useless-catch', 'no-useless-escape', 'no-with',
  'require-yield', 'use-isnan', 'valid-typeof',
].map((rule) => [rule, 'error']));

const browser = readonly([
  'AbortController', 'AbortSignal', 'CustomEvent', 'DOMParser', 'Element', 'Event', 'EventSource', 'FormData',
  'HTMLElement', 'IntersectionObserver', 'MutationObserver', 'Node', 'NodeList', 'ResizeObserver',
  'TextDecoder', 'URL', 'URLSearchParams', 'alert', 'cancelAnimationFrame',
  'clearInterval', 'clearTimeout', 'confirm', 'console', 'document', 'fetch',
  'getComputedStyle', 'history', 'localStorage', 'location', 'navigator',
  'requestAnimationFrame', 'sessionStorage', 'setInterval', 'setTimeout', 'window',
]);

const drupal = readonly(['CKEditor5', 'Drupal', 'drupalSettings', 'jQuery', 'once']);

module.exports = [
  {
    // Nur Custom-Code, nie Core/Contrib; js/vendor/ ist minifizierter Fremdcode.
    ignores: ['**/*', '!web/', '!web/{modules,themes}/', '!web/{modules,themes}/custom/', '!web/{modules,themes}/custom/**', '**/js/vendor/**'],
  },
  {
    files: ['web/{modules,themes}/custom/**/*.{js,cjs}'],
    languageOptions: {
      ecmaVersion: 'latest',
      sourceType: 'script',
      globals: { ...browser, ...drupal },
    },
    linterOptions: { reportUnusedDisableDirectives: 'error' },
    rules: {
      ...errorRules,
      // Stil-/Aufraeum-Befunde: sichtbar, blockieren nicht.
      'no-empty': 'warn',
      'no-unused-vars': 'warn',
    },
  },
  {
    // node:test-Dateien.
    files: ['web/modules/custom/*/tests/js/**/*.{js,cjs}'],
    languageOptions: {
      sourceType: 'commonjs',
      globals: readonly(['__dirname', 'process', 'require']),
    },
  },
];
