/**
 * @file
 * Unit-Tests fuer autosave-retry.js.
 *
 * Aufruf: node --test web/modules/custom/aeo_hub/tests/js/autosave-retry.test.js
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../js/autosave-retry.js'), 'utf8');

/**
 * Laedt das Skript mit Attrappen fuer Drupal, jQuery und DOM.
 */
function setup(t) {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  const button = { classes: new Set() };
  const state = { requests: 0, notices: [], warnings: [], messages: [], fail: true, contribError: 0, successes: 0 };
  const ajax = {
    element: button,
    ajaxing: false,
    elementSettings: { event: 'mousedown' },
    beforeSubmit() {},
    error(create) {
      throw create();
    },
  };
  // Wie Core/jquery.form: verwirft Requests bei ajaxing, uebergibt eine Kopie.
  const send = () => {
    if (ajax.ajaxing) {
      return;
    }
    const options = {
      error: () => state.contribError++,
      success: () => {
        ajax.ajaxing = false;
        state.successes++;
      },
    };
    ajax.ajaxing = true;
    ajax.beforeSubmit([], {}, options);
    state.requests++;
    (state.fail ? options.error : options.success)();
  };
  // Wie Core: schon der Konstruktor blendet die Meldung ein.
  class AjaxError extends Error {
    constructor(message) {
      super(message);
      AjaxError.messages.add(message);
    }
  }
  AjaxError.messages = { add: (message) => state.messages.push(message) };
  const Drupal = {
    AjaxError,
    behaviors: {},
    ajax: { instances: [null, ajax] },
    autosaveForm: { autosaveFormRunning: true },
  };
  const jQuery = () => ({
    addClass: (name) => button.classes.add(name),
    removeClass: (name) => button.classes.delete(name),
    trigger: (event) => {
      assert.strictEqual(event, 'mousedown');
      send();
    },
  });
  const document = {
    createElement: () => ({ style: {}, setAttribute() {} }),
    body: { appendChild: (element) => state.notices.push(element.textContent) },
  };
  vm.runInNewContext(source, { Drupal, jQuery, once: () => [button], document, setTimeout, console: { warn: (m) => state.warnings.push(m) } });
  Drupal.behaviors.aeoAutosaveRetry.attach(document);
  return { ajax, button, Drupal, send, state, tick: (ms) => t.mock.timers.tick(ms) };
}

test('wiederholt nach 5, 15 und 45 Sekunden und pausiert erst dann', (t) => {
  const { button, send, state, tick } = setup(t);
  send();
  let expected = 1;
  for (const delay of [5000, 15000, 45000]) {
    assert.ok(button.classes.has('is-disabled'));
    assert.strictEqual(state.notices.length, 0);
    tick(delay - 1);
    assert.strictEqual(state.requests, expected);
    tick(1);
    assert.strictEqual(state.requests, ++expected);
  }
  assert.strictEqual(state.notices.length, 1);
  assert.match(state.notices[0], /^Automatisch speichern pausiert/);
  assert.ok(button.classes.has('is-disabled'));
  tick(600000);
  assert.strictEqual(state.requests, 4);
  assert.strictEqual(state.contribError, 0);
});

test('Erfolg setzt die Zaehlung zurueck', (t) => {
  const { button, send, state, tick } = setup(t);
  send();
  tick(5000);
  state.fail = false;
  tick(15000);
  assert.strictEqual(state.successes, 1);
  assert.ok(!button.classes.has('is-disabled'));
  state.fail = true;
  send();
  tick(5000);
  assert.strictEqual(state.requests, 5);
  assert.strictEqual(state.notices.length, 0);
});

test('kein Retry nach dem Absenden des Formulars', (t) => {
  const { Drupal, send, state, tick } = setup(t);
  send();
  Drupal.autosaveForm.autosaveFormRunning = false;
  tick(60000);
  assert.strictEqual(state.requests, 1);
});

test('wartet auf andere laufende AJAX-Requests', (t) => {
  const { Drupal, send, state, tick } = setup(t);
  const upload = { ajaxing: true };
  Drupal.ajax.instances.push(upload);
  send();
  tick(5000);
  assert.strictEqual(state.requests, 1);
  upload.ajaxing = false;
  tick(1000);
  assert.strictEqual(state.requests, 2);
});

test('AjaxError landet nur in der Konsole, andere Fehler bleiben Fehler', (t) => {
  const { ajax, Drupal, state } = setup(t);
  ajax.error(() => new Drupal.AjaxError('HTTP 500'));
  assert.deepStrictEqual(state.warnings, ['HTTP 500']);
  assert.deepStrictEqual(state.messages, []);
  assert.throws(() => ajax.error(() => new TypeError('kaputt')), TypeError);
  // Meldungen anderer AJAX-Fehler erscheinen weiterhin.
  new Drupal.AjaxError('Upload');
  assert.deepStrictEqual(state.messages, ['Upload']);
});
