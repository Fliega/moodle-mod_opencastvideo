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
 * Private notes with the slide of the moment.
 *
 * @module     mod_opencastvideo/notes
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {deleteCancelPromise} from 'core/notification';
import {clock, fill, icon, make, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'note_new', 'note_save', 'note_placeholder', 'note_none', 'note_private', 'note_edit', 'note_delete', 'note_deleteconfirm',
    'note_saved', 'slidesaved', 'exportnotes', 'exportpdf', 'exportmarkdown', 'slideat', 'cancel',
];

class Notes {
    /**
     * @param {object} page
     * @param {HTMLElement} pane
     * @param {object} strings
     */
    constructor(page, pane, strings) {
        this.page = page;
        this.strings = strings;
        this.notes = [];
        // Notes that are being changed, by id. Their fields stay when the list is built again.
        this.changing = new Map();
        this.text = make('textarea', {
            'class': 'form-control', rows: 2, maxlength: 5000, placeholder: strings.note_placeholder,
            'aria-label': strings.note_new,
        });
        this.time = make('span', {'class': 'ocv-time', text: clock(0)});
        const save = make('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: strings.note_save});
        const form = make('form', {'class': 'ocv-form'}, [
            this.text,
            make('div', {'class': 'ocv-formrow'}, [this.time, save]),
        ]);
        this.list = make('div', {'class': 'ocv-list'});
        this.exports = make('div', {'class': 'ocv-export', hidden: true}, [
            make('span', {text: strings.exportnotes}),
            this.link('pdf', strings.exportpdf),
            this.link('md', strings.exportmarkdown),
        ]);
        pane.replaceChildren(form, this.list, this.exports);
        page.player.on('time', ({time}) => {
            // The time of a note is the moment when somebody starts to write.
            if (!this.text.value) {
                this.moment = Math.floor(time);
                this.time.textContent = clock(time);
            }
        });
        form.addEventListener('submit', async(event) => {
            event.preventDefault();
            if (this.text.value.trim() === '') {
                this.text.focus();
                return;
            }
            save.disabled = true;
            if (await this.save({id: 0, seconds: this.moment || 0, content: this.text.value, slide: false}, strings.note_saved)) {
                this.text.value = '';
            }
            save.disabled = false;
        });
        const snap = page.button('snap');
        snap?.addEventListener('click', async() => {
            snap.disabled = true;
            const seconds = Math.floor(page.player.time);
            if (await this.save({id: 0, seconds, content: '', slide: true}, fill(strings.slidesaved, clock(seconds)))) {
                const stage = page.region('stage');
                stage.classList.remove('ocv-flashing');
                void stage.offsetWidth;
                stage.classList.add('ocv-flashing');
            }
            snap.disabled = false;
        });
    }

    /**
     * Link to a file with all notes.
     *
     * @param {string} format
     * @param {string} text
     * @returns {HTMLElement}
     */
    link(format, text) {
        const {cmid} = this.page.config;
        const query = new URLSearchParams({id: cmid, e: this.page.data.id, format});
        return make('a', {'class': 'btn btn-secondary btn-sm', href: `${Config.wwwroot}/mod/opencastvideo/notes.php?${query}`}, [
            icon('download'), make('span', {text: ` ${text}`}),
        ]);
    }

    /**
     * Loads the notes.
     */
    async load() {
        this.notes = await this.page.call('get_notes');
        this.show();
    }

    /**
     * Saves a note.
     *
     * @param {object} note
     * @param {string} message
     * @returns {Promise<boolean>}
     */
    async save(note, message) {
        try {
            const saved = await this.page.call('save_note', note);
            this.notes = [
                ...this.notes.filter((one) => one.id !== saved.id),
                saved,
            ].sort((a, b) => a.seconds - b.seconds || a.id - b.id);
            this.changing.delete(note.id);
            this.show(saved.id);
            this.page.toast(message);
            return true;
        } catch (error) {
            this.page.fail(error, !note.slide);
            return false;
        }
    }

    /**
     * Shows all notes.
     *
     * @param {number} fresh Id of a new note
     */
    show(fresh = 0) {
        const count = this.page.root.querySelector('[data-count="notes"]');
        count.textContent = this.notes.length;
        count.hidden = !this.notes.length;
        this.exports.hidden = !this.notes.length;
        this.list.replaceChildren(...(this.notes.length ? this.notes.map((note) => this.build(note)) : [
            make('div', {'class': 'ocv-nothing'}, [
                make('p', {text: this.strings.note_none}),
                make('small', {text: this.strings.note_private}),
            ]),
        ]));
        const element = fresh && this.list.querySelector(`[data-note="${fresh}"]`);
        if (element) {
            element.classList.add('ocv-fresh');
            this.list.scrollTo({top: element.offsetTop - this.list.offsetTop - 12});
        }
    }

    /**
     * One note.
     *
     * @param {object} note
     * @returns {HTMLElement}
     */
    build(note) {
        const {strings, page} = this;
        const time = make('button', {type: 'button', 'class': 'ocv-time', text: clock(note.seconds)});
        time.addEventListener('click', () => page.play(note.seconds));
        const edit = make('button', {
            type: 'button',
            'class': 'ocv-small',
            'aria-label': strings.note_edit,
            title: strings.note_edit,
        },
            [icon('pen')]);
        const remove = make('button', {
            type: 'button', 'class': 'ocv-small', 'aria-label': strings.note_delete, title: strings.note_delete,
        }, [icon('trash')]);
        const text = this.changing.get(note.id) || make('p', {text: note.content, hidden: !note.content});
        const element = make('article', {'class': 'ocv-item', 'data-note': note.id}, [
            make('div', {'class': 'ocv-itemhead'}, [time, make('span', {'class': 'ocv-itemtools'}, [edit, remove])]),
            // The size keeps the space free until the picture is there. The browser takes the real proportions then.
            note.image ? make('img', {
                src: note.image, alt: fill(strings.slideat, clock(note.seconds)), loading: 'lazy', width: 16, height: 9,
            }) : null,
            text,
        ]);
        edit.addEventListener('click', () => this.edit(note, element.lastElementChild));
        remove.addEventListener('click', async() => {
            try {
                await deleteCancelPromise(strings.note_delete, strings.note_deleteconfirm);
            } catch (error) {
                return;
            }
            try {
                await page.call('delete_note', {eventid: undefined, id: note.id});
                this.notes = this.notes.filter((one) => one.id !== note.id);
                this.show();
            } catch (error) {
                this.page.fail(error);
            }
        });
        return element;
    }

    /**
     * Changes the text of a note in its place.
     *
     * @param {object} note
     * @param {HTMLElement} text
     */
    edit(note, text) {
        const {strings} = this;
        if (this.changing.has(note.id)) {
            this.changing.get(note.id).querySelector('textarea').focus();
            return;
        }
        const field = make('textarea', {'class': 'form-control', rows: 3, maxlength: 5000, 'aria-label': strings.note_edit});
        field.value = note.content;
        const cancel = make('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: strings.cancel});
        const save = make('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: strings.note_save});
        const form = make('form', {'class': 'ocv-form'}, [
            field,
            make('div', {'class': 'ocv-formrow'}, [cancel, save]),
        ]);
        cancel.addEventListener('click', () => {
            this.changing.delete(note.id);
            this.show();
        });
        form.addEventListener('submit', async(event) => {
            event.preventDefault();
            save.disabled = true;
            await this.save({id: note.id, seconds: note.seconds, content: field.value, slide: false}, strings.note_saved);
            save.disabled = false;
        });
        this.changing.set(note.id, form);
        text.replaceWith(form);
        field.focus();
    }
}

/**
 * Starts the notes.
 *
 * @param {object} page
 * @param {HTMLElement} pane
 */
export const init = async(page, pane) => {
    try {
        await new Notes(page, pane, await texts(KEYS)).load();
    } catch (error) {
        window.console.warn(error);
    }
};
