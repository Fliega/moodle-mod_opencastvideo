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
 * The page where teachers prepare a video.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {refusal, seen, send, server, settle, texts, type} from './kit/moodle.mjs';
import {answers, leaving, openStudio, pass, sent} from './site.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

const CHAPTERS = [{seconds: 0, title: '<img src=x onerror=alert(1)>'}, {seconds: 30, title: 'p<0.05 & more'}];
const POLL = {id: 9, seconds: 5, text: 'Is <b>this</b> clear?', options: ['Yes', 'No'], counts: [1, 0], choice: null};

test('chapters are shown as text, changed and saved once', async() => {
    const {root, find, toast} = await openStudio({chapters: CHAPTERS});
    const titles = () => [...root.querySelectorAll('[data-region="chapterrows"] .ocv-row')].map((row) => row.querySelectorAll('input')[1]);
    assert.deepEqual([titles().map((one) => one.value), root.querySelector('img'), leaving()], [CHAPTERS.map((one) => one.title), null, false]);
    type(titles()[1], 'Results & more');
    assert.equal(leaving(), true);
    answers({save_chapters: ({chapters}) => chapters});
    const save = find('[data-action="savechapters"]');
    save.click();
    save.click();
    await settle();
    assert.deepEqual(sent('save_chapters').map(({chapters}) => chapters.map((one) => one.title)), [[CHAPTERS[0].title, 'Results & more']]);
    assert.deepEqual([find('[data-region="chapterstate"]').textContent, save.disabled, leaving(), toast()], [texts.chapter_saved, true, false, '']);
});

test('a title typed while the chapters are being saved stays', async() => {
    const {root, find} = await openStudio({chapters: CHAPTERS});
    let answer;
    answers({save_chapters: () => new Promise((resolve) => {
        answer = resolve;
    })});
    const title = root.querySelectorAll('[data-region="chapterrows"] input')[3];
    type(title, 'First');
    find('[data-action="savechapters"]').click();
    await settle();
    type(title, 'First and second');
    answer(CHAPTERS);
    await settle();
    assert.ok(root.contains(title));
    assert.deepEqual([title.value, find('[data-action="savechapters"]').disabled, leaving()], ['First and second', false, true]);
});

for (const state of ['refused', 'down', 'garbage', 'hanging', 'loggedout']) {
    test(`server ${state}: nothing that is typed gets lost, and every form can be sent again`, async() => {
        const {root, find, toast} = await openStudio({chapters: CHAPTERS, polls: []});
        const message = texts[state === 'loggedout' ? 'textloggedout' : 'textnotsaved'];
        server.state = state;
        const title = root.querySelectorAll('[data-region="chapterrows"] input')[1];
        type(title, 'New title');
        find('[data-action="savechapters"]').click();
        await pass(61000);
        assert.deepEqual([title.value, find('[data-action="savechapters"]').disabled, toast()], ['New title', false, message]);

        find('[data-action="addpoll"]').click();
        await settle();
        const poll = find('.ocv-pollform');
        const [, question, one, two] = poll.querySelectorAll('input');
        type(question, 'n<30?');
        type(one, 'Yes');
        type(two, 'No');
        find('[data-region="toast"]').textContent = '';
        send(poll, 'submit');
        send(poll, 'submit');
        await pass(61000);
        assert.equal(sent('save_poll').length, 1);
        assert.deepEqual([question.value, one.value, poll.querySelector('[type="submit"]').disabled, toast()], ['n<30?', 'Yes', false, message]);

        const text = find('[data-text] textarea');
        type(text, 'Corrected by hand');
        find('[data-region="toast"]').textContent = '';
        find('[data-action="release"]').click();
        await pass(61000);
        assert.deepEqual([text.value, find('[data-action="release"]').disabled, toast()], ['Corrected by hand', false, message]);
        assert.deepEqual([leaving(), seen.went, seen.signin, seen.exceptions], [true, [], [], []]);
    });
}

test('a poll of a preset counts as typed, and is saved with its options', async() => {
    const {find} = await openStudio();
    find('[data-action="addpoll"]').click();
    await settle();
    assert.equal(leaving(), false);
    find('.ocv-pollform .ocv-chip').click();
    assert.equal(leaving(), true);
    answers({save_poll: {id: 12}});
    send(find('.ocv-pollform'), 'submit');
    await settle();
    const [poll] = sent('save_poll');
    assert.deepEqual([poll.id, poll.content, poll.options], [0, texts.poll_preset1, texts.poll_preset1_options.split('|').map((one) => one.trim())]);
    assert.deepEqual([seen.went.length > 0, leaving()], [true, false]);
});

test('a poll is deleted after a question, and stays when that fails', async() => {
    const {root, find, toast} = await openStudio({polls: [POLL]});
    const rows = () => root.querySelectorAll('[data-region="pollrows"] .ocv-row').length;
    assert.equal(root.querySelector('[data-region="pollrows"] b'), null);
    const [, remove] = root.querySelectorAll('[data-region="pollrows"] .ocv-small');
    remove.click();
    await settle();
    seen.questions[0].answer(false);
    await settle();
    assert.equal(sent('delete_poll').length, 0);
    server.state = 'down';
    remove.click();
    await settle();
    seen.questions[1].answer(true);
    await settle();
    assert.deepEqual([rows(), toast()], [1, texts.noanswer]);
    server.state = 'ok';
    answers({delete_poll: null});
    remove.click();
    await settle();
    seen.questions[2].answer(true);
    await settle();
    assert.equal(rows(), 0);
    assert.equal(find('[data-region="pollrows"]').children.length, 0);
});

test('a guest link is made once and shown', async() => {
    const {find} = await openStudio();
    const form = find('[data-region="guestform"]');
    form.elements.label.value = 'Speaker & guests';
    answers({create_guest_link: {url: 'https://moodle.test/guest?t=abc'}});
    send(form, 'submit');
    send(form, 'submit');
    await settle();
    assert.deepEqual(sent('create_guest_link').map(({label, days}) => [label, days]), [['Speaker & guests', 7]]);
    const place = find('[data-region="guestlink"]');
    assert.deepEqual([place.hidden, place.querySelector('input').value, form.elements.label.value], [false, 'https://moodle.test/guest?t=abc', '']);
    place.querySelector('button').click();
    await settle();
    assert.deepEqual(seen.copied, ['https://moodle.test/guest?t=abc']);
});

test('the page looks again for a text that is being written, but not while somebody corrects another one', async() => {
    const list = [{id: 31, title: 'Summary', ready: true, content: 'Old'}, {id: 32, title: 'Cards', waiting: true}];
    const ai = {enabled: true, captions: true, provider: 'Mock', languages: [], texts: list};
    await openStudio({}, {ai});
    await pass(21000);
    assert.ok(seen.went.length > 0);
    const {find} = await openStudio({}, {ai});
    type(find('[data-text] textarea'), 'Corrected');
    await pass(21000);
    assert.deepEqual(seen.went, []);
});

test('a refusal of Moodle is shown with its reason', async() => {
    const {find, toast} = await openStudio();
    answers({request_text: refusal('error_ailimit', 'The limit of today is reached')});
    send(find('[data-region="aiform"]'), 'submit');
    await settle();
    assert.deepEqual([seen.exceptions.map((one) => one.message), toast()], [['The limit of today is reached'], '']);
    assert.equal(find('[data-region="aiform"] button').disabled, false);
});

test('the policy for AI services is accepted on the page, also after the login has ended', async() => {
    const ai = {enabled: true, policy: true, captions: true, provider: 'Mock', languages: [], texts: []};
    const {find, toast} = await openStudio({}, {ai});
    const accepted = () => server.requests.filter((one) => one.name === 'core_ai_set_policy_status').length;
    server.state = 'loggedout';
    find('[data-action="policy"]').click();
    await settle();
    assert.deepEqual([accepted(), seen.went, toast() !== '' || seen.exceptions.length > 0], [1, [], true]);
    server.state = 'ok';
    server.answers({'core_ai_set_policy_status': {success: true}});
    find('[data-action="policy"]').click();
    await settle();
    assert.equal(accepted(), 2);
    assert.ok(seen.went.length > 0);
});
