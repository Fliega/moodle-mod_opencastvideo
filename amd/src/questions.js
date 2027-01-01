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
 * Questions at a time of the video.
 *
 * @module     mod_opencastvideo/questions
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {deleteCancelPromise} from 'core/notification';
import {clock, icon, make, texts} from 'mod_opencastvideo/util';

const KEYS = [
    'question_new', 'question_placeholder', 'question_ask', 'question_none', 'question_reply', 'question_resolve',
    'question_reopen',
    'question_answered', 'question_support', 'question_delete', 'question_deleteconfirm', 'question_sent', 'question_teacher',
    'question_visible', 'reply_placeholder', 'reply_send', 'filter_all', 'filter_open', 'filter_own', 'question_nomatch',
];

class Questions {
    /**
     * @param {object} page
     * @param {HTMLElement} pane
     * @param {object} strings
     */
    constructor(page, pane, strings) {
        this.page = page;
        this.strings = strings;
        this.filter = 'all';
        // Open replies by the id of the question. They stay when the list is built again.
        this.replies = new Map();
        this.text = make('textarea', {
            'class': 'form-control', rows: 2, maxlength: 3000, placeholder: strings.question_placeholder,
            'aria-label': strings.question_new,
        });
        this.time = make('span', {'class': 'ocv-time', text: clock(0)});
        const ask = make('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: strings.question_ask});
        const form = make('form', {'class': 'ocv-form', hidden: !page.config.participate}, [
            this.text,
            make('div', {'class': 'ocv-formrow'}, [this.time, ask]),
            make('small', {'class': 'ocv-info', text: strings.question_visible}),
        ]);
        this.chips = make('div', {'class': 'ocv-filter', role: 'group', hidden: true}, ['all', 'open', 'own'].map((name) => {
            const chip = make(
                'button',
                {type: 'button', 'class': 'ocv-chip', 'aria-pressed': name === 'all', text: strings[`filter_${name}`]}
            );
            chip.addEventListener('click', () => {
                this.filter = name;
                [...this.chips.children].forEach((one) => one.setAttribute('aria-pressed', one === chip));
                this.show();
            });
            return chip;
        }));
        this.list = make('div', {'class': 'ocv-list'});
        pane.replaceChildren(form, this.chips, this.list);
        page.player.on('time', ({time}) => {
            if (!this.text.value) {
                this.moment = Math.floor(time);
                this.time.textContent = clock(time);
            }
        });
        form.addEventListener('submit', async(event) => {
            event.preventDefault();
            const content = this.text.value;
            if (content.trim() === '') {
                this.text.focus();
                return;
            }
            ask.disabled = true;
            if (await this.send('ask_question', {seconds: this.moment || 0, content}, true)) {
                this.text.value = '';
                page.toast(strings.question_sent);
            }
            ask.disabled = false;
        });
    }

    /**
     * Calls a web service that answers with all questions.
     *
     * @param {string} name
     * @param {object} args
     * @param {boolean} written Whether somebody has typed what is sent
     * @returns {Promise<boolean>}
     */
    async send(name, args = {}, written = false) {
        try {
            this.page.data.questions = await this.page.call(name, args);
            if (name === 'reply_question') {
                this.replies.delete(args.id);
            }
            this.show();
            return true;
        } catch (error) {
            this.page.fail(error, written);
            return false;
        }
    }

    /**
     * Sends what a button stands for. A second click would take the first one back.
     *
     * @param {HTMLElement} button
     * @param {string} name
     * @param {object} args
     */
    async press(button, name, args) {
        if (button.disabled) {
            return;
        }
        button.disabled = true;
        await this.send(name, args);
        button.disabled = false;
    }

    /**
     * Shows the questions.
     */
    show() {
        const {data, root} = this.page;
        const open = data.questions.filter((question) => !question.resolved).length;
        const count = root.querySelector('[data-count="questions"]');
        count.textContent = open;
        count.hidden = !open;
        this.chips.hidden = data.questions.length < 4;
        const shown = data.questions.filter((question) => (
            this.filter === 'all' || (this.filter === 'open' ? !question.resolved : question.own)
        ));
        // Moving a field takes the focus away.
        const active = document.activeElement;
        this.list.replaceChildren(...(shown.length ? shown.map((question) => this.build(question)) : [
            make('div', {'class': 'ocv-nothing'}, [
                make('p', {text: data.questions.length ? this.strings.question_nomatch : this.strings.question_none}),
            ]),
        ]));
        if (active && this.list.contains(active)) {
            active.focus();
        }
        root.dispatchEvent(new CustomEvent('ocv-marks'));
    }

    /**
     * Name, picture and text of somebody.
     *
     * @param {object} text
     * @param {boolean} reply
     * @returns {HTMLElement[]}
     */
    author(text, reply) {
        const {strings} = this;
        const remove = make('button', {
            type: 'button', 'class': 'ocv-small', 'aria-label': strings.question_delete, title: strings.question_delete,
        }, [icon('trash')]);
        remove.addEventListener('click', async() => {
            try {
                await deleteCancelPromise(strings.question_delete, strings.question_deleteconfirm);
            } catch (error) {
                return;
            }
            this.send('delete_question', {id: text.id, reply});
        });
        return [
            make('div', {'class': 'ocv-itemhead'}, [
                text.picture ? make('img', {src: text.picture, alt: '', 'class': 'ocv-avatar'}) : null,
                make('strong', {text: text.name}),
                text.teacher ? make('span', {'class': 'ocv-badge', text: strings.question_teacher}) : null,
                make('small', {text: text.time}),
                text.candelete ? make('span', {'class': 'ocv-itemtools'}, [remove]) : null,
            ]),
            make('p', {text: text.content}),
        ];
    }

    /**
     * One question with its replies.
     *
     * @param {object} question
     * @returns {HTMLElement}
     */
    build(question) {
        const {strings, page} = this;
        const time = make('button', {type: 'button', 'class': 'ocv-time', text: clock(question.seconds)});
        time.addEventListener('click', () => page.play(question.seconds));
        const support = make('button', {
            type: 'button', 'class': 'ocv-chip', 'aria-pressed': question.supported,
            disabled: question.own || !page.config.participate,
            title: strings.question_support, 'aria-label': `${strings.question_support} (${question.votes})`,
        }, [icon('thumbs-up'), make('span', {text: ` ${question.votes}`})]);
        support.addEventListener('click', () => this.press(support, 'support_question', {id: question.id}));
        const reply = make('button', {type: 'button', 'class': 'ocv-chip', text: strings.question_reply});
        const resolve = make('button', {
            type: 'button', 'class': 'ocv-chip', text: question.resolved ? strings.question_reopen : strings.question_resolve,
        });
        resolve.addEventListener('click', () => (
            this.press(resolve, 'resolve_question', {id: question.id, resolved: !question.resolved})
        ));
        const place = make('div', {}, [this.replies.get(question.id)]);
        reply.addEventListener('click', () => this.openReply(question, place));
        return make('article', {'class': `ocv-item${question.resolved ? ' ocv-resolved' : ''}`, id: `question-${question.id}`}, [
            ...this.author(question, false),
            make('div', {'class': 'ocv-itemfoot'}, [
                time,
                support,
                page.config.participate ? reply : null,
                question.own || page.config.answer ? resolve : null,
                question.resolved ? make('span', {'class': 'ocv-badge ocv-good'}, [
                    icon('check'), make('span', {text: ` ${strings.question_answered}`}),
                ]) : null,
            ]),
            question.replies.length ? make('div', {'class': 'ocv-replies'}, question.replies.map((one) => (
                make('div', {'class': 'ocv-reply'}, this.author(one, true))
            ))) : null,
            place,
        ]);
    }

    /**
     * Opens the field for a reply.
     *
     * @param {object} question
     * @param {HTMLElement} place
     */
    openReply(question, place) {
        const {strings} = this;
        if (this.replies.has(question.id)) {
            this.replies.get(question.id).querySelector('textarea').focus();
            return;
        }
        const field = make('textarea', {
            'class': 'form-control', rows: 2, maxlength: 3000, placeholder: strings.reply_placeholder,
            'aria-label': strings.reply_placeholder,
        });
        const send = make('button', {type: 'submit', 'class': 'btn btn-primary btn-sm', text: strings.reply_send});
        const form = make('form', {'class': 'ocv-form'}, [field, make('div', {'class': 'ocv-formrow'}, [make('span'), send])]);
        form.addEventListener('submit', async(event) => {
            event.preventDefault();
            if (field.value.trim() !== '') {
                send.disabled = true;
                await this.send('reply_question', {id: question.id, content: field.value}, true);
                send.disabled = false;
            }
        });
        this.replies.set(question.id, form);
        place.replaceChildren(form);
        field.focus();
    }
}

/**
 * Starts the questions.
 *
 * @param {object} page
 * @param {HTMLElement} pane
 */
export const init = async(page, pane) => {
    page.data.questions = [];
    const questions = new Questions(page, pane, await texts(KEYS));
    await questions.send('get_questions');
    const place = window.location.hash && pane.querySelector(`[id="${window.location.hash.slice(1)}"]`);
    if (place) {
        place.classList.add('ocv-fresh');
        questions.list.scrollTo({top: place.offsetTop - questions.list.offsetTop - 12});
    }
};
