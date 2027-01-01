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
 * Search and podcast of a course.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, seen, server, settle, template, texts, type} from './kit/moodle.mjs';
import {answers, paper, pass, sent} from './site.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

const HIT = {type: 'caption', title: 'A <b>& B</b>', text: 'where p<0.05 is <img src=x onerror=alert(1)>', activity: 'Week 1', seconds: 65, url: '/x', image: ''};

const open = async() => {
    paper(template('hub', {hascards: true, courseid: 4, cards: [], podcast: true, haspodcast: true, total: '1 video'}));
    const root = document.querySelector('.ocv');
    await (await load('hub')).init(root);
    const find = (selector) => root.querySelector(selector);
    return {root, find, field: find('[data-region="search"] input'), hits: find('[data-region="hits"]')};
};

test('the search waits for the end of the typing, and shows texts as texts', async() => {
    const {field, hits, find} = await open();
    answers({search: [HIT]});
    type(field, 'p<0');
    await pass(100);
    type(field, 'p<0.05');
    await pass(400, 100);
    assert.deepEqual(sent('search'), [{courseid: 4, query: 'p<0.05'}]);
    assert.deepEqual([hits.querySelector('strong').textContent, hits.querySelector('mark').textContent, hits.querySelector('img'), hits.querySelector('b')],
        ['A <b>& B</b>', 'p<0.05', null, null]);
    type(field, '');
    await pass(400, 100);
    assert.deepEqual([hits.hidden, find('[data-region="content"]').hidden], [true, false]);
});

test('a late answer does not replace a newer one, and does not end its waiting', async() => {
    const {field, hits} = await open();
    const waiting = {};
    answers({search: ({query}) => new Promise((resolve) => {
        waiting[query] = resolve;
    })});
    type(field, 'old');
    await pass(400, 100);
    type(field, 'new');
    await pass(400, 100);
    waiting.old([HIT]);
    await settle();
    assert.deepEqual([hits.querySelector('a'), hits.classList.contains('ocv-busy')], [null, true]);
    waiting.new([]);
    await settle();
    assert.deepEqual([hits.textContent.includes(texts.search_none), hits.classList.contains('ocv-busy')], [true, false]);
});

for (const state of ['refused', 'down', 'garbage', 'hanging', 'loggedout']) {
    test(`server ${state}: search and podcast say so in their place`, async() => {
        const {field, hits, find} = await open();
        const message = texts[state === 'loggedout' ? 'nologin' : 'noanswer'];
        server.state = state;
        type(field, 'sorting');
        await pass(61000);
        assert.deepEqual([hits.textContent, hits.classList.contains('ocv-busy'), field.value], [message, false, 'sorting']);
        const button = find('[data-action="podcast"]');
        button.click();
        button.click();
        await pass(61000);
        assert.equal(sent('create_podcast').length, 1);
        assert.deepEqual([find('[data-region="podcastlink"]').textContent, button.disabled, button.hidden], [message, false, false]);
        assert.deepEqual([seen.exceptions, seen.signin, seen.went], [[], [], []]);
    });
}

test('the podcast address is shown and copied, and ended after a question', async() => {
    const {find} = await open();
    answers({create_podcast: {url: 'https://moodle.test/podcast?t=abc'}, delete_podcast: null});
    find('[data-action="podcast"]').click();
    await settle();
    find('[data-region="podcastlink"] button').click();
    await settle();
    assert.deepEqual(seen.copied, ['https://moodle.test/podcast?t=abc']);
    find('[data-action="podcastend"]').click();
    await settle();
    seen.questions[0].answer(true);
    await settle();
    assert.deepEqual([sent('delete_podcast'), seen.went], [[{courseid: 4}], ['reload']]);
});
