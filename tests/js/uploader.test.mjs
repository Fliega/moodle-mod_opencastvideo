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
 * Uploads that break off, hang, are stopped or run into an ended session.
 *
 * @module     mod_opencastvideo/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {afterEach, beforeEach, mock, test} from 'node:test';
import {load, refusal, seen, send, server, settle, texts} from './kit/moodle.mjs';
import {answers, leaving, openStudio, pass, sent} from './site.mjs';

beforeEach(() => mock.timers.enable({apis: ['setTimeout', 'setInterval', 'Date'], now: 1000000}));
afterEach(() => mock.timers.reset());

const PIECE = 'upload.php';
const pieces = () => server.named(PIECE).map(({name}) => Number(new URL(name).searchParams.get('offset')));
const video = (name, size = 10) => new File(['x'.repeat(size)], name, {type: 'video/mp4'});

/** The form with files in it. */
const open = async(files = [video('Lecture_1.mp4')], config = {}) => {
    const studio = await openStudio(config, {upload: {accept: '.mp4', limit: '1 GB', title: '', presenter: 'Sarah'}, video: null});
    answers({get_uploads: [], start_upload: {id: 3, chunk: 4}, finish_upload: null, delete_upload: null, [PIECE]: null});
    server.answers({[PIECE]: null});
    const {find} = studio;
    const form = find('[data-region="uploadform"]');
    const field = find('[data-region="files"]');
    field.files = files;
    send(field, 'change');
    await pass(11000);
    server.requests.length = 0;
    // The server has everything up to the end of the piece that it was sent.
    let size = 0;
    server.answers({[PIECE]: (body) => {
        size += body.size;
        return {size};
    }});
    return {...studio, form, state: () => find('[data-region="uploadstate"]').textContent,
        ready: () => [find('[data-region="uploading"]').hidden, find('[data-region="drop"]').hidden, leaving()]};
};
const READY = [true, false, false];

test('files are sent in order, piece by piece, and only once', async() => {
    const {form, ready} = await open();
    send(form, 'submit');
    send(form, 'submit');
    await settle(40);
    assert.equal(sent('start_upload').length, 1);
    assert.deepEqual(sent('start_upload')[0].clips.map(({name, size, title}) => [name, size, title]), [['Lecture_1.mp4', 10, 'Lecture 1']]);
    assert.deepEqual([pieces(), sent('finish_upload'), ready(), seen.alerts], [[0, 4, 8], [{id: 3}], READY, []]);
});

test('files that are too large or of another kind are refused before anything is sent', async() => {
    const {root, find} = await open([video('b.mp4', 60), video('a.mp4', 60), new File(['x'], '<b>notes</b>.docx')], {maxsize: 100});
    const names = [...root.querySelectorAll('.ocv-clipname > span')].map((one) => one.textContent);
    assert.deepEqual(names, ['a.mp4', 'b.mp4']);
    assert.ok(find('[data-region="clipinfo"]').classList.contains('ocv-fault'));
    assert.equal(find('[data-region="uploaddetails"] [type="submit"]').disabled, true);
});

test('a lost connection: the piece is sent again and the upload goes on', async() => {
    const {form, state, ready} = await open();
    const good = server.list[PIECE];
    let calls = 0;
    server.answers({[PIECE]: (body) => {
        if (++calls === 2) {
            throw new TypeError('Failed to fetch');
        }
        return good(body);
    }});
    send(form, 'submit');
    await settle(20);
    assert.equal(state(), texts.upload_waiting);
    assert.equal(leaving(), true);
    await pass(2000);
    assert.deepEqual([pieces(), sent('finish_upload').length, ready()], [[0, 4, 4, 8], 1, READY]);
});

test('a server that takes nothing ends the upload instead of being asked for ever', async() => {
    const {form, ready} = await open();
    server.answers({[PIECE]: {size: 0}});
    send(form, 'submit');
    await pass(70000);
    assert.equal(pieces().length, 6);
    assert.deepEqual([seen.alerts.map((one) => one.message), ready()], [[texts.noanswer], READY]);
    assert.deepEqual(sent('delete_upload').map(({id}) => id), [3]);
});

test('a lost answer at the end is asked for again', async() => {
    const {form, ready} = await open();
    let calls = 0;
    answers({finish_upload: () => {
        if (++calls < 3) {
            throw new TypeError('Failed to fetch');
        }
        return null;
    }});
    send(form, 'submit');
    await pass(6000);
    assert.deepEqual([calls, ready(), seen.alerts, sent('delete_upload')], [3, READY, [], []]);
});

for (const where of ['start_upload', PIECE, 'finish_upload']) {
    test(`the session ends at ${where}: the reason is told, and the files stay in the form`, async() => {
        const {form, root, ready} = await open();
        const gone = where === PIECE ? {error: 'Log in', errorcode: 'servicerequireslogin'} : refusal('servicerequireslogin');
        if (where === PIECE) {
            server.answers({[PIECE]: gone});
        } else {
            answers({[where]: gone});
        }
        send(form, 'submit');
        await pass(3000);
        assert.deepEqual(seen.alerts.map((one) => one.message), [texts.upload_loggedout]);
        assert.deepEqual([ready(), sent('delete_upload'), root.querySelectorAll('.ocv-clipname').length], [READY, [], 1]);
        assert.deepEqual([seen.signin, seen.went], [[], []]);
    });
}

test('an upload can be stopped while it waits for a connection', async() => {
    const {form, find, ready} = await open();
    server.answers({[PIECE]: () => {
        throw new TypeError('Failed to fetch');
    }});
    send(form, 'submit');
    await pass(5000);
    find('[data-action="stop"]').click();
    await settle();
    seen.questions[0].answer(true);
    await settle(20);
    assert.deepEqual([ready(), seen.alerts, sent('delete_upload').length], [READY, [], 1]);
    const before = pieces().length;
    await pass(60000);
    assert.equal(pieces().length, before);
});

test('a stop while the upload is being started counts too', async() => {
    const {form, find, ready} = await open();
    let answer;
    answers({start_upload: () => new Promise((resolve) => {
        answer = resolve;
    })});
    send(form, 'submit');
    await settle();
    find('[data-action="stop"]').click();
    await settle();
    seen.questions[0].answer(true);
    await settle();
    answer({id: 3, chunk: 4});
    await settle(20);
    assert.deepEqual([pieces(), sent('delete_upload').length, ready()], [[], 1, READY]);
});

test('a piece that never gets an answer is given up and sent again', async() => {
    const {form, ready} = await open();
    answers({start_upload: () => {
        server.state = 'hanging';
        return {id: 3, chunk: 4};
    }});
    send(form, 'submit');
    await pass(299000);
    assert.deepEqual([pieces(), leaving()], [[0], true]);
    server.state = 'ok';
    await pass(5000);
    assert.deepEqual([pieces(), sent('finish_upload').length, ready()], [[0, 0, 4, 8], 1, READY]);
});

test('the list keeps its content while Moodle does not answer, and looks again', async() => {
    const {root, find} = await open([]);
    const row = {id: 3, title: 'A <b>& B</b>', status: 'processing', time: 'now', own: true, error: ''};
    answers({get_uploads: [row]});
    await pass(61000);
    const list = find('[data-region="uploads"]');
    assert.equal(list.children.length, 1);
    server.state = 'down';
    await pass(61000);
    assert.ok(list.textContent.includes('A <b>& B</b>'));
    server.state = 'ok';
    answers({get_uploads: [{...row, status: 'failed', error: 'Opencast said no'}]});
    await pass(120000);
    assert.ok(list.textContent.includes('Opencast said no'));
    const remove = root.querySelector('[data-region="uploads"] button');
    server.state = 'down';
    remove.click();
    remove.click();
    await settle();
    assert.equal(sent('delete_upload').length, 1);
    assert.deepEqual([seen.alerts.map((one) => one.message), remove.disabled], [[texts.noanswer], false]);
});

test('a recording that is ready loads the page again, but not while somebody writes', async() => {
    const row = {id: 3, title: 'Lecture', status: 'processing', time: 'now', own: true, error: ''};
    for (const busy of [false, true]) {
        const {root} = await open([]);
        const Uploader = (await load('uploader')).default;
        const uploader = new Uploader(root, {cmid: 7, viewurl: '/view'}, () => busy);
        answers({get_uploads: [row]});
        await uploader.start();
        await settle();
        seen.went.length = 0;
        answers({get_uploads: [{...row, status: 'done'}]});
        await uploader.watch();
        assert.deepEqual(seen.went, busy ? [] : ['reload']);
    }
});
