(function ($, settings) {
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

    $(function () {
        const js = CodeMirror.fromTextArea(document.getElementById('ccload_config_js'), {
            readOnly: !settings.editJS, lineNumbers: true, mode: 'javascript', gutters: ['CodeMirror-lint-markers'], lint: true
        });
        CodeMirror.fromTextArea(document.getElementById('ccload_custom_css'), {
            readOnly: !settings.editCSS, lineNumbers: true, mode: 'css'
        });

        const table = $('#ccload-consent-api-mapping-table tbody');
        const selections = Object.assign(Object.create(null), settings.mapping);
        function refresh() {
            const names = categories(js);
            table.empty();
            $('#ccload-save-mapping').prop('disabled', !names.length);
            if (!names.length) {
                const message = 'No editable categories found. Check the category names and object syntax.';
                table.append($('<tr>').append($('<td>').attr('colspan', 2).text(message)));
            }
            for (const name of names) {
                const select = $('<select>').attr({
                    name: 'ccload_wp_consent_api_mapping[' + name + ']', 'aria-label': name
                });
                select.append(new Option('Do not map', ''));
                for (const [value, label] of Object.entries(settings.categories)) {
                    select.append(new Option(label, value));
                }
                select.val(selections[name] || '').on('change', function () {
                    selections[name] = this.value;
                });
                table.append($('<tr>').append($('<th>').text(name), $('<td>').append(select)));
            }
        }
        js.on('change', refresh);
        refresh();
    });
})(jQuery, window.ccloadEditor);
