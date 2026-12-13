(function (settings) {
    'use strict';

    // Read literal category definitions without evaluating editor contents.
    function categories(editor) {
        const tokens = [];
        for (let line = 0; line < editor.lineCount(); line++) {
            for (const token of editor.getLineTokens(line, true)) {
                if (token.type !== 'comment' && token.string.trim()) tokens.push(token.string);
            }
        }

        function key(token) {
            return token && token.replace(/^(['"])(.*)\1$/, '$2');
        }

        const start = tokens.findIndex((token, i) =>
            key(token) === 'categories' && tokens[i + 1] === ':' && tokens[i + 2] === '{');
        if (start < 0) return [];
        const names = [];
        let i = start + 3;
        while (i < tokens.length && tokens[i] !== '}') {
            const name = key(tokens[i++]);
            if (!/^[A-Za-z0-9_.-]+$/.test(name) || tokens[i++] !== ':' || tokens[i++] !== '{') return [];
            let depth = 1;
            let readOnly = false;
            while (i < tokens.length && depth) {
                const token = tokens[i++];
                if (depth === 1 && key(token) === 'readOnly' && tokens[i] === ':') {
                    readOnly = tokens[i + 1] !== 'false';
                }
                if (token === '{') depth++;
                if (token === '}') depth--;
            }
            if (depth || ![',', '}'].includes(tokens[i])) return [];
            if (!readOnly) names.push(name);
            if (tokens[i] === ',') i++;
        }
        return tokens[i] === '}' ? names : [];
    }

    function init() {
        const source = document.getElementById('ccload-source');
        if (source) {
            const update = () => document.querySelectorAll('#ccload [data-source]').forEach(node => {
                node.hidden = !node.dataset.source.split(' ').includes(source.value);
            });
            source.addEventListener('change', update);
            update();
        }

        const wp = window.wp || {};
        const field = document.querySelector('#ccload [data-editor]');
        if (field && settings.editor && wp.codeEditor) {
            const options = settings.editor;
            options.codemirror.readOnly = field.readOnly;
            const editor = wp.codeEditor.initialize(field, options).codemirror;
            editor.on('change', () => field.dispatchEvent(new Event('input', {bubbles: true})));
        }

        const table = document.getElementById('ccload-mappings');
        if (table) {
            const names = new Set(Object.keys(settings.mapping));
            // Tokenise only. Never run administrator-authored code in wp-admin.
            if (wp.CodeMirror && settings.editor) {
                const parser = wp.CodeMirror(document.createElement('div'), {mode: 'javascript', readOnly: true});
                document.querySelectorAll('[data-category-source]').forEach(node => {
                    parser.setValue(node.value);
                    categories(parser).forEach(name => names.add(name));
                });
            }
            function add(name) {
                const row = table.insertRow();
                const heading = document.createElement('th');
                heading.scope = 'row';
                heading.textContent = name;
                row.appendChild(heading);
                const select = document.createElement('select');
                select.name = 'ccload_wp_consent_api_mapping[' + name + ']';
                select.setAttribute('aria-label', name);
                select.add(new Option('Do not map', ''));
                Object.entries(settings.categories).forEach(([value, label]) => select.add(new Option(label, value)));
                if (Object.prototype.hasOwnProperty.call(settings.mapping, name)) select.value = settings.mapping[name];
                row.insertCell().appendChild(select);
                document.getElementById('ccload-save-mapping').disabled = false;
                return select;
            }
            names.forEach(add);
            const feedback = document.getElementById('ccload-feedback');
            if (!names.size) feedback.textContent = 'Enter category names manually if automatic detection is unavailable.';
            const input = document.getElementById('ccload-category');
            document.getElementById('ccload-add').addEventListener('click', () => {
                const name = input.value.trim();
                if (!/^[A-Za-z0-9_.-]+$/.test(name) || names.has(name)) {
                    feedback.textContent = 'Choose a unique category using letters, digits, dots, underscores or hyphens.';
                    return;
                }
                names.add(name);
                feedback.textContent = '';
                input.value = '';
                add(name).focus();
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    document.getElementById('ccload-add').click();
                }
            });
        }
        let dirty = false;
        const panel = document.getElementById('ccload');
        panel.addEventListener('input', () => { dirty = true; });
        panel.addEventListener('submit', () => { dirty = false; });
        window.addEventListener('beforeunload', event => {
            if (dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})(window.ccloadEditor);
