(function () {
    'use strict';

    // Both this file and the optional combined admin script live beside jodit/.
    const base = new URL('jodit/', document.currentScript.src);
    let assets;

    function loadJodit() {
        const css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = new URL('jodit.min.css', base);

        const script = document.createElement('script');
        script.src = new URL('jodit.min.js', base);

        return Promise.all([css, script].map(asset => new Promise((resolve, reject) => {
            asset.onload = resolve;
            asset.onerror = reject;
            document.head.appendChild(asset);
        })));
    }

    function uploader(textarea) {
        const names = new Map();
        const url = new URL(textarea.dataset.editorUpload, location.href);

        return {
            url: url.origin === location.origin ? url.href : '',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.content || window.LA?.token || ''
            },
            process(response) {
                response.data.items.forEach(item => names.set(item.file, item.name));
                return response.data;
            },
            getDisplayName(baseurl, file) {
                return names.get(file) || file;
            }
        };
    }

    function editClasses(editor, dialog, suggestions) {
        const range = editor.s.range.cloneRange();
        const elements = [];
        let node = editor.s.current();
        while (node && node !== editor.editor && editor.editor.contains(node)) {
            if (node.nodeType === Node.ELEMENT_NODE && node.tagName !== 'BR') {
                elements.push(node);
            }
            node = node.parentElement;
        }

        const select = dialog.querySelector('select');
        const input = dialog.querySelector('input');
        const choices = dialog.querySelector('.editor-suggestions');
        select.replaceChildren();
        if (editor.s.isInsideArea && !range.collapsed && range.toString()) {
            select.add(new Option('Selected text', 'text'));
        }
        elements.forEach((element, index) => select.add(new Option(element.localName, index)));
        if (!select.options.length) {
            editor.message.info('Place the cursor inside an element or select some text.');
            return;
        }

        select.onchange = () => {
            input.value = elements[select.value]?.getAttribute('class') || '';
        };
        select.onchange();
        choices.replaceChildren();
        suggestions.forEach(name => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-default btn-sm';
            button.textContent = name;
            button.onclick = () => {
                const classes = new Set(input.value.split(/\s+/).filter(Boolean));
                if (!classes.delete(name)) {
                    classes.add(name);
                }
                input.value = [...classes].join(' ');
            };
            choices.appendChild(button);
        });

        const apply = () => {
            const classes = input.value.trim();
            dialog.close();
            editor.s.selectRange(range);
            if (select.value === 'text') {
                if (classes) {
                    editor.s.wrapInTag('span').forEach(span => span.setAttribute('class', classes));
                }
            } else if (classes) {
                elements[select.value].setAttribute('class', classes);
            } else {
                elements[select.value].removeAttribute('class');
            }
            editor.setEditorValue();
        };

        dialog.querySelector('[data-apply]').onclick = apply;
        dialog.querySelector('[data-cancel]').onclick = () => dialog.close();
        input.onkeydown = event => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                apply();
            }
        };
        dialog.showModal();
        input.focus();
    }

    customElements.define('la-editor', class extends HTMLElement {
        async connectedCallback() {
            // Nested forms and PJAX can add or remove fields after page load.
            const textarea = this.querySelector(':scope > textarea[data-editor-upload]');
            if (!textarea || this.closest('.jodit-container')) {
                return;
            }

            assets = assets || loadJodit();
            try {
                await assets;
            } catch {
                console.error('Unable to load Jodit. Check the published laravel-admin assets.');
                return;
            }
            if (!this.isConnected || this.editor) {
                return;
            }

            const dialog = this.querySelector(':scope > dialog');
            const suggestions = JSON.parse(textarea.dataset.editorClasses);
            const editor = this.editor = Jodit.make(textarea, {
                language: document.documentElement.lang || 'auto',
                minHeight: 240,
                readonly: textarea.readOnly,
                disabled: textarea.disabled,
                useInputsPlaceholder: false,
                placeholder: $('<span>').text(textarea.placeholder).html(),
                sourceEditor: 'area',
                beautifyHTML: false,
                cleanHTML: {collapseEmptyValueToEmptyString: true},
                uploader: uploader(textarea),
                buttons: 'paragraph,bold,italic,underline,strikethrough,eraser,|,ul,ol,outdent,indent,align,|,link,image,file,table,hr,symbols,|,brush,font,fontsize,|,undo,redo,source,fullsize',
                buttonsMD: 'paragraph,bold,italic,ul,ol,align,|,link,image,file,table,|,undo,redo,dots',
                buttonsSM: 'paragraph,bold,italic,ul,link,image,file,dots',
                buttonsXS: 'bold,italic,link,image,file,dots',
                extraButtons: [{
                    name: 'classes',
                    text: 'CSS',
                    tooltip: dialog.getAttribute('aria-label'),
                    exec: () => editClasses(editor, dialog, suggestions)
                }]
            });

            editor.e.on(editor.editor, 'click', event => {
                // Let the user edit links without starting PJAX navigation.
                if (event.target.closest('a')) {
                    event.preventDefault();
                }
                // Clicking an image can leave the caret in the previous block.
                if (event.target.tagName === 'IMG') {
                    editor.s.select(event.target);
                }
            });

            const source = editor.workplace.querySelector(':scope > .jodit-source > textarea');
            // Source mode delays changes. Sync before native validation and submission.
            editor.e.on(source, 'input', () => { textarea.value = source.value; });
            editor.e.on(textarea, 'invalid', event => {
                event.preventDefault();
                (editor.isEditorMode() ? editor.editor : source).focus();
                editor.message.error(textarea.validationMessage);
            });

            if (textarea.form) {
                editor.e.on(textarea.form, 'submit', () => {
                    editor.setEditorValue(editor.isEditorMode() ? undefined : source.value);
                });
                editor.e.on(textarea.form, 'reset', () => {
                    editor.async.setTimeout(() => { editor.value = textarea.value; }, 0);
                });
            }
        }

        disconnectedCallback() {
            this.editor?.destruct();
            this.editor = null;
        }
    });
})();
