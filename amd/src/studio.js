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
 * Page where teachers prepare a video.
 *
 * @module     mod_opencastvideo/studio
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {deleteCancelPromise} from 'core/notification';
import Uploader from 'mod_opencastvideo/uploader';
import {acceptPolicy, call} from 'mod_opencastvideo/repository';
import {report} from 'mod_opencastvideo/fault';
import {clock, copy, fill, icon, make, readingTime, seconds, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'chapter_time', 'chapter_title', 'chapter_remove', 'chapter_unsaved', 'chapter_saved', 'chapter_none', 'chapter_nosuggestion',
    'poll_time', 'poll_question', 'poll_option', 'poll_optionmore', 'poll_save', 'poll_delete', 'poll_deleteconfirm', 'poll_edit',
    'poll_votes', 'poll_presets', 'poll_preset1', 'poll_preset1_options', 'poll_preset2', 'poll_preset2_options', 'poll_votesgone',
    'error_time', 'cancel', 'copied', 'copyfailed', 'guest_once', 'guest_revoke', 'guest_revokeconfirm', 'copylink',
    'ai_deleteconfirm', 'ai_delete',
];

/**
 * What the parts of the page share.
 */
class Studio {
    /**
     * @param {HTMLElement} root
     * @param {object} config
     * @param {object} strings
     */
    constructor(root, config, strings) {
        Object.assign(this, {root, config, strings});
        // Parts with something that is typed but not saved. The page must not go away then without a question.
        this.unsaved = new Set();
        window.addEventListener('beforeunload', (event) => {
            if (this.isUnsaved()) {
                event.preventDefault();
            }
        });
    }

    /**
     * Whether something on the page is not saved.
     *
     * @returns {boolean}
     */
    isUnsaved() {
        return [...this.unsaved].some((element) => this.root.contains(element));
    }

    /**
     * Shows a part of the page after a reload.
     *
     * @param {string} name
     */
    reload(name) {
        window.location.hash = name;
        window.location.reload();
    }

    /**
     * Tells that something did not work.
     *
     * @param {Error} error
     * @param {boolean} written Whether somebody has typed what was sent
     */
    fail(error, written = false) {
        report(error, (text) => this.toast(text), written);
    }

    /**
     * Part of the page.
     *
     * @param {string} name
     * @returns {HTMLElement|null}
     */
    region(name) {
        return this.root.querySelector(`[data-region="${name}"]`);
    }

    /**
     * Listens to a button.
     *
     * @param {string} name
     * @param {Function} handler
     * @param {boolean} written Whether the button sends what somebody has typed
     */
    on(name, handler, written = false) {
        this.root.querySelectorAll(`[data-action="${name}"]`).forEach((button) => button.addEventListener('click', async() => {
            button.disabled = true;
            try {
                await handler(button);
            } catch (error) {
                this.fail(error, written);
            } finally {
                button.disabled = false;
            }
        }));
    }

    /**
     * Sends a form once, also when somebody presses Enter twice.
     *
     * @param {HTMLFormElement} form
     * @param {Function} handler
     */
    onSubmit(form, handler) {
        let busy = false;
        form.addEventListener('submit', async(event) => {
            event.preventDefault();
            if (busy) {
                return;
            }
            busy = true;
            const button = form.querySelector('[type="submit"]');
            button.disabled = true;
            try {
                await handler(form.elements);
            } catch (error) {
                this.fail(error, true);
            } finally {
                busy = false;
                button.disabled = false;
            }
        });
    }

    /**
     * Calls a web service for the video.
     *
     * @param {string} name
     * @param {object} args
     * @returns {Promise}
     */
    call(name, args = {}) {
        return call(name, {cmid: this.config.cmid, eventid: this.config.eventid, ...args});
    }

    /**
     * Shows a short message.
     *
     * @param {string} text
     */
    toast(text) {
        const toast = this.region('toast');
        toast.textContent = text;
        toast.classList.add('ocv-shown');
        window.clearTimeout(this.timer);
        this.timer = window.setTimeout(() => toast.classList.remove('ocv-shown'), readingTime(text));
    }

    /**
     * Copies a text and says so.
     *
     * @param {string} text
     */
    async copy(text) {
        this.toast(await copy(text) ? this.strings.copied : this.strings.copyfailed);
    }

    /**
     * Field for a time such as 4:05.
     *
     * @param {number} value
     * @param {string} label
     * @returns {HTMLInputElement}
     */
    timeField(value, label) {
        const field = make('input', {
            type: 'text', 'class': 'form-control ocv-timefield', value: clock(value), 'aria-label': label, inputmode: 'numeric',
        });
        field.addEventListener('input', () => {
            const time = seconds(field.value);
            field.setCustomValidity(time === null || time > this.config.duration ? fill(
                this.strings.error_time,
                clock(this.config.duration)
            ) : '');
        });
        return field;
    }

    /**
     * Asks before something is deleted.
     *
     * @param {string} title
     * @param {string} text
     * @returns {Promise<boolean>}
     */
    async sure(title, text) {
        try {
            await deleteCancelPromise(title, text);
            return true;
        } catch (error) {
            return false;
        }
    }
}

/**
 * List of chapters.
 *
 * @param {Studio} studio
 */
const setUpChapters = (studio) => {
    const {strings, config} = studio;
    const list = studio.region('chapterrows');
    const state = studio.region('chapterstate');
    const save = studio.root.querySelector('[data-action="savechapters"]');
    const changed = () => {
        save.disabled = false;
        studio.unsaved.add(list);
        state.textContent = strings.chapter_unsaved;
    };
    const row = (chapter) => {
        const time = studio.timeField(chapter.seconds, strings.chapter_time);
        const title = make('input', {
            type: 'text', 'class': 'form-control', value: chapter.title, maxlength: 255, placeholder: strings.chapter_title,
            'aria-label': strings.chapter_title,
        });
        const remove = make('button', {
            type: 'button', 'class': 'ocv-small', 'aria-label': strings.chapter_remove, title: strings.chapter_remove,
        }, [icon('xmark')]);
        const element = make('li', {'class': 'ocv-row'}, [time, title, remove]);
        [time, title].forEach((field) => field.addEventListener('input', changed));
        remove.addEventListener('click', () => {
            element.remove();
            changed();
        });
        return element;
    };
    const show = (chapters) => list.replaceChildren(...(chapters.length ? chapters.map(row) : [
        make('li', {'class': 'ocv-info', text: strings.chapter_none}),
    ]));
    const rows = () => [...list.querySelectorAll('.ocv-row')];
    show(config.chapters);
    studio.on('addchapter', () => {
        const last = rows().pop();
        const start = last ? Math.min(config.duration, (seconds(last.querySelector('input').value) || 0) + 60) : 0;
        if (!last) {
            list.replaceChildren();
        }
        const element = row({seconds: start, title: ''});
        list.append(element);
        element.querySelectorAll('input')[1].focus();
        changed();
    });
    studio.on('suggest', async() => {
        const found = await studio.call('suggest_chapters');
        if (found.length) {
            show(found);
            changed();
        } else {
            studio.toast(strings.chapter_nosuggestion);
        }
    });
    save.addEventListener('click', async() => {
        const wrong = rows().flatMap((one) => [...one.querySelectorAll('input')]).find((field) => !field.reportValidity());
        if (wrong) {
            return;
        }
        save.disabled = true;
        try {
            const chapters = rows().map((one) => {
                const [time, title] = one.querySelectorAll('input');
                return {seconds: seconds(time.value) || 0, title: title.value.trim()};
            }).filter((chapter) => chapter.title);
            const saved = await studio.call('save_chapters', {chapters});
            if (!save.disabled) {
                // Somebody has typed on while this was sent. The new list must not replace that.
                return;
            }
            show(saved);
            studio.unsaved.delete(list);
            state.textContent = strings.chapter_saved;
        } catch (error) {
            save.disabled = false;
            studio.fail(error, true);
        }
    });
};

/**
 * Form for one poll.
 *
 * @param {Studio} studio
 * @param {object} poll
 * @returns {HTMLElement}
 */
const buildPollForm = (studio, poll) => {
    const {strings} = studio;
    const time = studio.timeField(poll.seconds, strings.poll_time);
    const question = make('input', {
        type: 'text', 'class': 'form-control', value: poll.text, maxlength: 500, required: true, placeholder: strings.poll_question,
        'aria-label': strings.poll_question,
    });
    const options = make('div', {'class': 'ocv-options'});
    const option = (text) => make('input', {
        type: 'text', 'class': 'form-control', value: text, maxlength: 200,
        placeholder: fill(strings.poll_option, options.children.length + 1),
        'aria-label': fill(strings.poll_option, options.children.length + 1),
    });
    const fillIn = (values) => {
        options.replaceChildren();
        values.forEach((value) => options.append(option(value)));
        while (options.children.length < 2) {
            options.append(option(''));
        }
    };
    fillIn(poll.options);
    const more = make('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: strings.poll_optionmore});
    more.addEventListener('click', () => {
        options.append(option(''));
        options.lastElementChild.focus();
        more.hidden = options.children.length >= 6;
    });
    const presets = [1, 2].map((number) => {
        const chip = make('button', {type: 'button', 'class': 'ocv-chip', text: strings[`poll_preset${number}`]});
        chip.addEventListener('click', () => {
            question.value = strings[`poll_preset${number}`];
            fillIn(strings[`poll_preset${number}_options`].split('|').map((text) => text.trim()));
            studio.unsaved.add(form);
        });
        return chip;
    });
    const cancel = make('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: strings.cancel});
    const save = make('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: strings.poll_save});
    const form = make('form', {'class': 'ocv-pollform'}, [
        poll.id ? make('small', {'class': 'ocv-info', text: strings.poll_votesgone})
            : make('div', {'class': 'ocv-filter'}, [make('small', {text: strings.poll_presets}), ...presets]),
        make('div', {'class': 'ocv-row'}, [time, question]),
        options,
        make('div', {'class': 'ocv-actions'}, [save, more, cancel]),
    ]);
    form.addEventListener('input', () => studio.unsaved.add(form));
    cancel.addEventListener('click', () => {
        studio.unsaved.delete(form);
        studio.reload('polls');
    });
    studio.onSubmit(form, async() => {
        await studio.call('save_poll', {
            id: poll.id,
            seconds: seconds(time.value) || 0,
            content: question.value,
            options: [...options.children].map((field) => field.value).filter((text) => text.trim() !== ''),
        });
        studio.unsaved.delete(form);
        studio.reload('polls');
    });
    return make('li', {}, [form]);
};

/**
 * List of polls.
 *
 * @param {Studio} studio
 */
const setUpPolls = (studio) => {
    const {strings, config} = studio;
    const list = studio.region('pollrows');
    list.replaceChildren(...config.polls.map((poll) => {
        const votes = (poll.counts || []).reduce((sum, count) => sum + count, 0);
        const edit = make('button', {
            type: 'button',
            'class': 'ocv-small',
            'aria-label': strings.poll_edit,
            title: strings.poll_edit,
        },
            [icon('pen')]);
        const remove = make('button', {
            type: 'button', 'class': 'ocv-small', 'aria-label': strings.poll_delete, title: strings.poll_delete,
        }, [icon('trash')]);
        const element = make('li', {'class': 'ocv-row'}, [
            make('span', {'class': 'ocv-time', text: clock(poll.seconds)}),
            make('span', {'class': 'ocv-grow'}, [
                make('strong', {text: poll.text}),
                make('small', {text: `${poll.options.join(' · ')} (${fill(strings.poll_votes, votes)})`}),
            ]),
            edit,
            remove,
        ]);
        edit.addEventListener('click', () => element.replaceWith(buildPollForm(studio, poll)));
        remove.addEventListener('click', async() => {
            if (await studio.sure(strings.poll_delete, strings.poll_deleteconfirm)) {
                await studio.call(
                    'delete_poll',
                    {eventid: undefined, id: poll.id}
                ).then(() => element.remove()).catch((error) => studio.fail(error));
            }
        });
        return element;
    }));
    studio.on('addpoll', () => {
        const form = buildPollForm(studio, {id: 0, seconds: 0, text: '', options: []});
        list.append(form);
        form.querySelector('input').focus();
    });
};

/**
 * Links and code for other places.
 *
 * @param {Studio} studio
 */
const setUpShare = (studio) => {
    const {strings, config} = studio;
    studio.on('copylink', (button) => {
        const url = new URL(button.dataset.url);
        const time = seconds(studio.region('linktime').value);
        if (time) {
            url.searchParams.set('t', time);
        }
        return studio.copy(url.href);
    });
    studio.on('copyembed', (button) => studio.copy(button.dataset.code));
    const guests = studio.region('guestform');
    if (guests) {
        studio.onSubmit(guests, async({label, days}) => {
            const {url} = await studio.call('create_guest_link', {label: label.value, days: Number(days.value) || 7});
            const button = make('button', {type: 'button', 'class': 'btn btn-primary btn-sm', text: strings.copylink});
            button.addEventListener('click', () => studio.copy(url));
            const place = studio.region('guestlink');
            place.replaceChildren(
                make('input', {'class': 'form-control', readonly: true, value: url, 'aria-label': label.value}),
                button,
                make('small', {text: strings.guest_once}),
            );
            place.hidden = false;
            label.value = '';
        });
    }
    studio.on('revoke', async(button) => {
        if (await studio.sure(strings.guest_revoke, strings.guest_revokeconfirm)) {
            await call('revoke_guest_link', {cmid: config.cmid, id: Number(button.dataset.id)});
            button.closest('li').remove();
        }
    });
};

/**
 * Texts of the AI service.
 *
 * @param {Studio} studio
 */
const setUpTexts = (studio) => {
    const {strings, config, root} = studio;
    const reload = () => studio.reload('texts');
    studio.on('policy', async() => {
        await acceptPolicy(window.M.cfg.contextid);
        reload();
    });
    const wish = studio.region('aiform');
    if (wish) {
        studio.onSubmit(wish, async({type, lang}) => {
            await studio.call('request_text', {type: type.value, lang: lang.value});
            reload();
        });
    }
    root.querySelectorAll('[data-text] textarea').forEach((field) => {
        field.addEventListener('input', () => studio.unsaved.add(field));
    });
    const save = (published) => async(button) => {
        const box = button.closest('[data-text]');
        const field = box.querySelector('textarea');
        await call('save_text', {cmid: config.cmid, id: Number(box.dataset.text), content: field.value, published});
        studio.unsaved.delete(field);
        reload();
    };
    studio.on('release', save(true), true);
    studio.on('keep', save(false), true);
    studio.on('deletetext', async(button) => {
        if (await studio.sure(strings.ai_delete, strings.ai_deleteconfirm)) {
            const box = button.closest('[data-text]');
            await call('delete_text', {cmid: config.cmid, id: Number(box.dataset.text)});
            box.remove();
        }
    });
    if (root.querySelector('[data-waiting]')) {
        window.setTimeout(() => {
            // Nobody loses a text that is being corrected.
            if (!studio.isUnsaved()) {
                reload();
            }
        }, 20000);
    }
};

/**
 * Starts the page.
 *
 * @param {HTMLElement} root
 */
export const init = async(root) => {
    const config = JSON.parse(root.dataset.config);
    const studio = new Studio(root, config, await texts(KEYS));
    root.querySelector('[data-action="pick"]')?.addEventListener('change', (event) => {
        window.location.href = event.target.value;
    });
    if (studio.region('uploadform')) {
        new Uploader(root, config, () => studio.isUnsaved()).start();
    }
    if (studio.region('chapterrows')) {
        setUpChapters(studio);
        setUpPolls(studio);
        setUpShare(studio);
        setUpTexts(studio);
    }
};
