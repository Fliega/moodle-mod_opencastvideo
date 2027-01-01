// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Every module can be loaded, and requests tell what went wrong.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {answers, pass, sent} from './site.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

for (const name of modules()) {
    test(`${name} loads and exports something`, async() => {
        page();
        assert.ok(Object.keys(await load(name)).length);
    });
}

const LOGIN = 'loggedout';
for (const [state, read, written] of [['refused', 'noanswer', 'textnotsaved'], ['down', 'noanswer', 'textnotsaved'],
    ['garbage', 'noanswer', 'textnotsaved'], ['hanging', 'noanswer', 'textnotsaved'], [LOGIN, 'nologin', 'textloggedout']]) {
    test(`server ${state}: the request ends, nobody is sent to another page, and the message is for people`, async() => {
        page();
        answers({get_notes: []});
        const {call} = await load('repository');
        const {explain, report, isLoggedOut} = await load('fault');
        server.state = state;
        const waiting = call('get_notes', {cmid: 7}).then(() => null, (error) => error);
        await pass(61000);
        const error = await waiting;
        assert.ok(error instanceof Error);
        assert.equal(isLoggedOut(error), state === LOGIN);
        assert.deepEqual([await explain(error), await explain(error, true)], [texts[read], texts[written]]);
        const toasts = [];
        await report(error, (text) => toasts.push(text), true);
        assert.deepEqual([toasts, seen.exceptions, seen.signin, seen.went, seen.pending], [[texts[written]], [], [], [], []]);
    });
}

test('a reason that Moodle gives is shown as Moodle does', async() => {
    page();
    answers({get_notes: refusal('nopermissions', 'You may not do this')});
    const {call} = await load('repository');
    const {explain, report} = await load('fault');
    const error = await call('get_notes', {}).catch((one) => one);
    assert.equal(await explain(error), '');
    await report(error, () => assert.fail('no short message'));
    assert.equal(seen.exceptions[0].message, 'You may not do this');
});

test('progress is sent so that the browser finishes it after the page was closed', async() => {
    page();
    answers({save_progress: {overall: 5}});
    const options = [];
    const real = globalThis.fetch;
    globalThis.fetch = (address, more) => {
        options.push(more);
        return real(address, more);
    };
    const {saveProgress} = await load('repository');
    assert.deepEqual(await saveProgress({pieces: [1]}), {overall: 5});
    assert.equal(options[0].keepalive, true);
    assert.deepEqual(sent('save_progress'), [{pieces: [1]}]);
});

test('times, marked words and texts from other people', async() => {
    page();
    const {clock, seconds, highlight, make, fill} = await load('util');
    assert.deepEqual([0, 59.9, 65, 3661, 360000, -3].map(clock), ['0:00', '0:59', '1:05', '1:01:01', '100:00:00', '0:00']);
    assert.deepEqual(['1:05', '1:01:01', ' 90 ', '1:2:3:4', 'x', '', '1:', '-5'].map(seconds), [65, 3661, 90, null, null, null, null, null]);
    const box = make('p', {}, highlight('a+b (p<0.05) <img src=x onerror=alert(1)>', ['a+b', '(p<0.05)', 'x']));
    assert.equal(box.textContent, 'a+b (p<0.05) <img src=x onerror=alert(1)>');
    assert.deepEqual([...box.querySelectorAll('mark')].map((one) => one.textContent), ['a+b', '(p<0.05)']);
    assert.equal(box.querySelector('img'), null);
    // Signs that mean something in a replacement stay as they are.
    assert.equal(fill('Found {$a}', '$& $1'), 'Found $& $1');
    await settle();
});
