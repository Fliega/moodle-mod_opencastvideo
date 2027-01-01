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
 * The page for watching: player, progress, polls, notes, questions.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {choose, seen, send, server, settle, texts, type} from './kit/moodle.mjs';
import {answers, EVENT, openWatch, pass, sent} from './site.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

const question = (id, more = {}) => ({id, seconds: 5, content: 'Why p<0.05?', name: 'Ann <b>A</b> & B', picture: '', time: 'today', teacher: false,
    own: false, candelete: false, votes: 0, supported: false, resolved: false, replies: [], ...more});
const note = (id, content) => ({id, seconds: 5 * id, content, image: ''});

test('progress counts what was played, not what was skipped', async() => {
    const {player, find} = await openWatch();
    find('[data-action="play"]').click();
    await settle();
    player.run(12);
    player.emit('time', {time: 45, before: 12});
    player.time = 45;
    player.run(2);
    await player.pause();
    await settle();
    assert.deepEqual(sent('save_progress').map(({pieces, position, eventid}) => [pieces, position, eventid]), [[[0], 47, EVENT]]);
    assert.equal(find('[data-region="percent"]').textContent, '10');
});

test('the last short piece of a video counts, and a video without a length does no harm', async() => {
    for (const [duration, wanted] of [[13, [1]], [0, []]]) {
        const {player, find} = await openWatch({duration});
        find('[data-action="play"]').click();
        await settle();
        player.time = 10;
        player.run(2);
        await player.pause();
        await settle();
        assert.deepEqual(sent('save_progress')[0].pieces.filter((piece) => piece * 10 < duration), wanted);
    }
});

for (const [state, key] of [['refused', 'notsaved'], ['down', 'notsaved'], ['garbage', 'notsaved'], ['hanging', 'notsaved'], ['loggedout', 'loggedout']]) {
    test(`server ${state}: the video goes on, what was watched is kept and sent later`, async() => {
        const {player, find, toast} = await openWatch();
        find('[data-action="play"]').click();
        await settle();
        server.state = state;
        player.run(8);
        await player.pause();
        await pass(16000);
        assert.equal(toast(), texts[key]);
        assert.deepEqual([seen.signin, seen.went, seen.exceptions], [[], [], []]);
        server.state = 'ok';
        await player.play();
        await pass(41000);
        assert.deepEqual(sent('save_progress').at(-1).pieces.concat(sent('save_progress').at(-2).pieces), [0]);
        assert.equal(find('[data-region="percent"]').textContent, '10');
    });
}

test('a poll stops the video, counts one answer, and can be answered again after a fault', async() => {
    const poll = {id: 9, seconds: 5, text: 'Is <b>it</b> clear?', options: ['Yes', 'No & no'], counts: null, choice: null};
    const {player, find, root, toast} = await openWatch({polls: [poll]});
    find('[data-action="play"]').click();
    await settle();
    player.run(6);
    await settle();
    const choices = () => [...root.querySelectorAll('.ocv-choice')];
    assert.deepEqual([player.playing, choices().map((one) => one.textContent), root.querySelector('.ocv-poll b')], [false, ['Yes', 'No & no'], null]);
    server.state = 'loggedout';
    choices()[1].click();
    choices()[0].click();
    await settle();
    assert.equal(sent('answer_poll').length, 1);
    assert.deepEqual([toast(), choices().some((one) => one.disabled)], [texts.nologin, false]);
    server.state = 'ok';
    answers({answer_poll: {counts: [1, 3]}});
    choices()[1].click();
    await settle();
    assert.deepEqual([...root.querySelectorAll('.ocv-resultrow')].map((row) => row.children[1].textContent), ['25%', '75%']);
    player.time = 0;
    await player.play(0);
    player.run(6);
    assert.equal(player.playing, true);
});

test('a file that cannot be played gets new addresses once, then a card', async() => {
    const {player, find, root} = await openWatch();
    player.problem = new Error('403');
    find('[data-action="play"]').click();
    await settle(20);
    assert.equal(player.renewed.id, EVENT);
    find('[data-action="play"]').click();
    await settle(20);
    assert.ok(root.querySelector('.ocv-card').textContent.includes(texts.error_play));
});

test('an ended login is named when the video cannot go on', async() => {
    const {player, find, root} = await openWatch();
    player.problem = new Error('403');
    server.state = 'loggedout';
    find('[data-action="play"]').click();
    await settle(20);
    const card = root.querySelector('.ocv-card');
    assert.ok(card.textContent.includes(texts.nologin));
    card.querySelector('button').click();
    assert.deepEqual(seen.went, ['reload']);
});

test('a key moment is sent once, and a fault says so', async() => {
    const {find, toast} = await openWatch();
    const button = find('[data-action="moment"]');
    server.state = 'down';
    button.click();
    button.click();
    await settle();
    assert.deepEqual([sent('toggle_moment').length, button.disabled, toast()], [1, false, texts.noanswer]);
});

test('a note is kept when it cannot be saved, and saved once after that', async() => {
    const {pane, toast} = await openWatch();
    const form = pane('notes').querySelector('form');
    const field = form.querySelector('textarea');
    type(field, 'p<0.05 & <b>more</b>');
    for (const [state, key] of [['loggedout', 'textloggedout'], ['down', 'textnotsaved']]) {
        server.state = state;
        send(form, 'submit');
        await settle();
        assert.deepEqual([field.value, form.querySelector('button').disabled, toast()], ['p<0.05 & <b>more</b>', false, texts[key]]);
    }
    server.state = 'ok';
    answers({save_note: ({content}) => note(1, content)});
    send(form, 'submit');
    await settle();
    const item = pane('notes').querySelector('.ocv-item');
    assert.deepEqual([field.value, item.querySelector('p').textContent, item.querySelector('b')], ['', 'p<0.05 & <b>more</b>', null]);
});

test('a note that is being changed stays open when another one is saved', async() => {
    const {pane, find} = await openWatch();
    answers({save_note: ({id, content}) => note(id || 1, content)});
    const form = pane('notes').querySelector('form');
    const add = async(content, id) => {
        answers({save_note: (args) => note(args.id || id, args.content)});
        type(form.querySelector('textarea'), content);
        send(form, 'submit');
        await settle();
    };
    await add('One', 1);
    find('[data-note="1"] .ocv-small').click();
    type(find('[data-note="1"] textarea'), 'One, longer');
    await add('Two', 2);
    const field = find('[data-note="1"] textarea');
    assert.equal(field.value, 'One, longer');
    send(find('[data-note="1"] form'), 'submit');
    await settle();
    assert.deepEqual([find('[data-note="1"] textarea'), find('[data-note="1"] p').textContent], [null, 'One, longer']);
});

test('questions: an open reply stays when the list is built again, and one click is one vote', async() => {
    const {pane, player} = await openWatch();
    const list = [question(1), question(2, {own: true})];
    let vote;
    answers({ask_question: () => list, support_question: () => new Promise((resolve) => {
        vote = resolve;
    })});
    const form = pane('questions').querySelector('form');
    player.emit('time', {time: 12, before: 11});
    type(form.querySelector('textarea'), 'What is n<30?');
    send(form, 'submit');
    await settle();
    assert.deepEqual(sent('ask_question').map(({seconds, content}) => [seconds, content]), [[12, 'What is n<30?']]);
    const item = () => pane('questions').querySelector('#question-1');
    assert.deepEqual([item().querySelector('strong').textContent, item().querySelector('b')], ['Ann <b>A</b> & B', null]);
    const [support, reply] = item().querySelectorAll('.ocv-chip');
    reply.click();
    type(item().querySelector('textarea'), 'Because');
    support.click();
    support.click();
    await settle();
    assert.equal(sent('support_question').length, 1);
    vote([{...question(1), votes: 1, supported: true}, list[1]]);
    await settle();
    assert.equal(item().querySelector('textarea').value, 'Because');
    // The second click on "Reply" goes back to the text instead of starting a new one.
    item().querySelectorAll('.ocv-chip')[1].click();
    assert.equal(item().querySelector('textarea').value, 'Because');
    server.state = 'loggedout';
    send(item().querySelector('form'), 'submit');
    await settle();
    assert.equal(item().querySelector('textarea').value, 'Because');
    server.state = 'ok';
    answers({reply_question: [{...question(1), replies: [{...question(8), content: 'Because'}]}, list[1]]});
    send(item().querySelector('form'), 'submit');
    await settle();
    assert.deepEqual([item().querySelector('textarea'), item().querySelectorAll('.ocv-reply').length], [null, 1]);
});

test('a transcript that cannot be loaded can be asked for again, and a failed change of the language is taken back', async() => {
    const LANGUAGES = [{code: 'en', name: 'English'}, {code: 'de', name: 'Deutsch'}];
    const answer = (lang, content) => ({lang, languages: LANGUAGES, slides: [], cues: [{start: 5000, end: 6000, text: content}]});
    const {pane, toast} = await openWatch({}, {}, {get_transcript: new TypeError('Failed to fetch')});
    const box = pane('transcript');
    assert.equal(box.querySelector('[role="alert"] p').textContent, texts.loadfailed);
    answers({get_transcript: answer('en', 'p<0.05 & <b>more</b>')});
    box.querySelector('[role="alert"] button').click();
    await settle();
    assert.deepEqual([box.querySelector('.ocv-cuetext').textContent, box.querySelector('b')], ['p<0.05 & <b>more</b>', null]);
    const field = box.querySelector('input');
    type(field, 'p<0.05');
    assert.equal(box.querySelector('mark').textContent, 'p<0.05');
    const language = box.querySelector('select');
    server.state = 'down';
    choose(language, 'de');
    await settle();
    assert.deepEqual([language.value, toast(), box.querySelectorAll('.ocv-cue').length], ['en', texts.noanswer, 1]);
    server.state = 'ok';
    answers({get_transcript: ({lang}) => answer(lang, 'Text in ' + lang)});
    choose(language, 'de');
    await settle();
    assert.deepEqual([language.value, box.querySelector('.ocv-cuetext').textContent], ['de', 'Text in de']);
});

for (const [state, key] of [['down', 'noanswer'], ['hanging', 'noanswer'], ['loggedout', 'nologin']]) {
    test(`server ${state} while the page opens: the reason stands on the picture`, async() => {
        const {find} = await openWatch({}, {}, {}, state);
        await pass(61000);
        assert.equal(find('[data-region="poster"] [role="alert"]').textContent, texts[key]);
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('a video that was taken back since the page was made loads the page again', async() => {
    await openWatch({status: 'unpublished'});
    assert.deepEqual(seen.went, ['reload']);
});
