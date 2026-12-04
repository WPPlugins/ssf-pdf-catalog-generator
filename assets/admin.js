/* SSF PDF Catalog admin. No provider credentials are returned to this client. */
(() => {
    'use strict';
    const $ = s => document.querySelector(s),
        $$ = s => Array.from(document.querySelectorAll(s));
    if (!$('#ssfpc')) return;
    let state = {
            records: [],
            profiles: {}
        },
        selected = new Set(),
        objectURL = '';
    const languages = {
        en: 'English',
        es: 'Spanish',
        fr: 'French',
        de: 'German',
        it: 'Italian',
        pt: 'Portuguese',
        ar: 'Arabic',
        ur: 'Urdu',
        fa: 'Persian',
        he: 'Hebrew',
        tr: 'Turkish',
        id: 'Indonesian'
    };
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    } [c]));

    function notice(s, error = false) {
        $('#pc-notice').textContent = s;
        $('#pc-notice').classList.toggle('error', error);
    }
    async function api(op, payload = {}) {
        const body = new URLSearchParams({
            action: 'ssfpc',
            nonce: SSFPC.nonce,
            op,
            payload: JSON.stringify(payload)
        });
        const response = await fetch(SSFPC.ajax, {
            method: 'POST',
            credentials: 'same-origin',
            body
        });
        let j;
        try {
            j = await response.json();
        } catch (e) {
            throw Error('The server did not return JSON. Check PHP limits and the server error log.');
        }
        if (!j.success) throw Error(j.data?.message || 'Request failed.');
        return j.data;
    }
    async function run(fn) {
        const buttons = $$('#ssfpc button');
        buttons.forEach(b => b.disabled = true);
        try {
            await fn();
        } catch (e) {
            notice(e.message, true);
        } finally {
            buttons.forEach(b => b.disabled = false);
        }
    }

    function tab(name) {
        $$('[data-panel]').forEach(p => p.hidden = p.dataset.panel !== name);
        $$('[data-tab]').forEach(b => b.classList.toggle('active', b.dataset.tab === name));
        if (name === 'export') selection();
    }

    function fill(form, obj) {
        for (const [k, v] of Object.entries(obj)) {
            const f = form.elements.namedItem(k);
            if (!f) continue;
            if (f.type === 'checkbox') f.checked = !!v;
            else f.value = v ?? '';
        }
    }

    function formData(form) {
        const out = Object.fromEntries(new FormData(form));
        form.querySelectorAll('[type=checkbox]').forEach(e => out[e.name] = e.checked);
        return out;
    }

    function record(id) {
        return state.records.find(r => r.id === Number(id));
    }

    function replace(r) {
        const i = state.records.findIndex(x => x.id === r.id);
        if (i < 0) state.records.push(r);
        else state.records[i] = r;
        render();
    }

    function options() {
        const prev = $$('.pc-products').map(e => e.value);
        $$('.pc-products').forEach((e, i) => {
            e.innerHTML = state.records.map(r => `<option value="${r.id}">${esc(r.data.name)} · ${esc(r.data.sku)}</option>`).join('');
            if (record(prev[i])) e.value = prev[i];
        });
    }

    function render() {
        options();
        const category = $('#pc-category').value;
        $('#pc-category').innerHTML = '<option value="">All categories</option>' + [...new Set(state.records.map(r => r.data.category).filter(Boolean))].sort().map(c => `<option>${esc(c)}</option>`).join('');
        $('#pc-category').value = category;
        const q = $('#pc-search').value.toLowerCase();
        const rows = state.records.filter(r => (!category || r.data.category === category) && (r.data.name + ' ' + r.data.sku).toLowerCase().includes(q));
        $('#pc-library').innerHTML = rows.length ? `<table><thead><tr><th><span class="screen-reader-text">Select</span></th><th>Product / model</th><th>Category</th><th>Document status</th><th>Actions</th></tr></thead><tbody>${rows.map(r=>`<tr><td><input type="checkbox" data-select="${r.id}" aria-label="Select ${esc(r.data.name)}" ${selected.has(r.id)?'checked':''}></td><td><strong>${esc(r.data.name)}</strong><small>${esc(r.data.sku||'No SKU')}</small></td><td>${esc(r.data.category)}</td><td>${Object.keys(r.approved).map(l=>`<span class="pc-badge ${r.stale.includes(l)?'warn':''}">${esc(l.toUpperCase())} ${r.stale.includes(l)?'needs review':'approved'}</span>`).join('')||'<span class="pc-badge warn">Not approved</span>'}${r.warnings.length?`<small>${esc(r.warnings.join(' · '))}</small>`:''}</td><td><button data-edit="${r.id}">Edit</button> <button data-review="${r.id}">Review</button></td></tr>`).join('')}</tbody></table>` : '<div class="pc-card"><h3>No matching products yet</h3><p>Add your first product or import an exact WooCommerce model.</p></div>';
        $('#pc-count').textContent = `${state.records.length} records · ${selected.size} selected`;
        selection();
    }

    function selection() {
        $('#pc-selection').textContent = selected.size ? 'Selected: ' + [...selected].map(id => record(id)?.data.name).filter(Boolean).join(', ') : 'Select products in the Product library first.';
    }

    function edit(id) {
        const r = record(id);
        const f = $('#pc-editor');
        f.reset();
        fill(f, r ? {
            id: r.id,
            ...r.data,
            specs: r.data.specs.map(s => s.label + ' | ' + s.value).join('\n')
        } : {
            id: 0,
            language: 'en'
        });
        $('#pc-edit-status').textContent = r ? 'Editing record #' + r.id : 'New record';
        $('#pc-shortcode').textContent = r ? `Public embed: [ssfpc_catalog id="${r.id}" language="en"]` : '';
        tab('editor');
    }

    function review() {
        const r = record($('#pc-review-product').value),
            lang = $('#pc-review-language').value;
        if (!r) {
            $('#pc-source').textContent = 'Add a product first.';
            $('#pc-draft').innerHTML = '';
            return;
        }
        const map = {
            name: r.data.name,
            description: r.data.description,
            category: r.data.category
        };
        r.data.specs.forEach((s, i) => map['spec_' + i] = s.label);
        const draft = r.drafts[lang]?.map || map;
        $('#pc-source').textContent = r.data.name + '\n' + r.data.sku + '\n\n' + r.data.description + '\n\n' + r.data.specs.map(s => s.label + ': ' + s.value).join('\n');
        $('#pc-draft').innerHTML = Object.keys(map).map(k => `<label>${k==='name'?'Product name':k==='description'?'Description':k==='category'?'Category':'Specification label: '+esc(map[k])}${k==='description'?`<textarea data-field="${esc(k)}" rows="7" dir="auto">${esc(draft[k])}</textarea>`:`<input data-field="${esc(k)}" dir="auto" value="${esc(draft[k])}">`}</label>`).join('');
        $('#pc-review-status').textContent = r.stale.includes(lang) ? 'Source changed. The last approved PDF is preserved until you approve a reviewed replacement.' : r.approved[lang] ? 'Approved ' + r.approved[lang].approved_at : 'No approved edition in this language yet.';
    }
    async function saveDraft() {
        const id = Number($('#pc-review-product').value);
        if (!id) throw Error('Select a product.');
        const map = {};
        $$('#pc-draft [data-field]').forEach(e => map[e.dataset.field] = e.value);
        const r = await api('draft', {
            id,
            language: $('#pc-review-language').value,
            source_hash: record(id).source_hash,
            map
        });
        replace(r);
        return r;
    }

    function binary(result, download) {
        const bytes = Uint8Array.from(atob(result.data), c => c.charCodeAt(0));
        const url = URL.createObjectURL(new Blob([bytes], {
            type: result.mime
        }));
        if (download) {
            const a = document.createElement('a');
            a.href = url;
            a.download = result.name;
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 30000);
        } else {
            if (objectURL) URL.revokeObjectURL(objectURL);
            objectURL = url;
            $('#pc-preview-frame').src = url;
            $('#pc-preview-frame').hidden = false;
            tab('export');
        }
    }
    async function pdf(download = false, ids = [...selected], preview = false, language = $('#pc-export-language').value) {
        if (ids.length !== 1) throw Error('Select one product for its datasheet.');
        notice('Generating document…');
        const result = await api('pdf', {
            ids,
            language,
            preview
        });
        binary(result, download);
        notice(preview ? 'Draft preview ready. Approval is still required.' : 'Document ready.');
    }
    $$('.pc-languages').forEach(e => e.innerHTML = Object.entries(languages).map(([code, name]) => `<option value="${code}">${name}</option>`).join(''));
    document.addEventListener('click', e => {
        const b = e.target.closest('#ssfpc button');
        if (!b) return;
        if (b.dataset.tab) tab(b.dataset.tab);
        if (b.dataset.edit) edit(b.dataset.edit);
        if (b.dataset.review) {
            $('#pc-review-product').value = b.dataset.review;
            review();
            tab('review');
        }
        if (b.dataset.media) {
            const type = b.dataset.media === 'manual' ? 'application/pdf' : 'image';
            const frame = wp.media({
                title: type === 'image' ? 'Choose a JPG or PNG image' : 'Choose a PDF manual',
                library: {
                    type
                },
                multiple: false
            });
            frame.on('select', () => {
                $('#' + b.dataset.form).elements[b.dataset.media].value = frame.state().get('selection').first().toJSON().id;
            });
            frame.open();
        }
        if (b.dataset.woo) run(async () => {
            const r = await api('woo_import', {
                id: Number(b.dataset.woo)
            });
            replace(r);
            notice('Imported exact product/variation. Review before approval.');
        });
    });
    $('#pc-library').addEventListener('change', e => {
        if (e.target.dataset.select) {
            const id = Number(e.target.dataset.select);
            e.target.checked ? selected.add(id) : selected.delete(id);
            render();
        }
    });
    $('#pc-search').oninput = render;
    $('#pc-category').onchange = render;
    $('#pc-select-all').onclick = () => {
        $$('[data-select]').forEach(e => selected.add(Number(e.dataset.select)));
        render();
    };
    $('#pc-clear-selection').onclick = () => {
        selected.clear();
        render();
    };
    $('#pc-new').onclick = () => edit(0);
    $('#pc-editor').onsubmit = e => {
        e.preventDefault();
        run(async () => {
            const d = formData(e.target);
            d.specs = d.specs.split('\n').filter(x => x.trim()).map(line => {
                const n = line.indexOf('|');
                if (n < 1) throw Error('Each specification needs Label | Value.');
                return {
                    label: line.slice(0, n).trim(),
                    value: line.slice(n + 1).trim()
                };
            });
            const r = await api('save', {
                id: Number(d.id),
                data: d
            });
            replace(r);
            fill(e.target, {
                id: r.id
            });
            $('#pc-review-product').value = r.id;
            $('#pc-edit-status').textContent = 'Saved record #' + r.id;
            notice('Product saved. Existing approved editions remain unchanged.');
        });
    };
    $('#pc-go-review').onclick = () => {
        $('#pc-review-product').value = $('#pc-editor').elements.id.value;
        review();
        tab('review');
    };
    $('#pc-review-product').onchange = review;
    $('#pc-review-language').onchange = review;
    $('#pc-save-draft').onclick = () => run(async () => {
        await saveDraft();
        review();
        notice('Reviewed draft saved. Approve when ready.');
    });
    $('#pc-approve').onclick = () => run(async () => {
        const r = await saveDraft();
        replace(await api('approve', {
            id: r.id,
            language: $('#pc-review-language').value
        }));
        review();
        notice('Edition approved. This snapshot is now available for PDF export.');
    });
    $('#pc-preview-draft').onclick = () => run(async () => {
        const r = await saveDraft();
        await pdf(false, [r.id], true, $('#pc-review-language').value);
    });
    $('#pc-preview').onclick = () => run(() => pdf());
    $('#pc-download').onclick = () => run(() => pdf(true));
    $('#pc-brand').onsubmit = e => {
        e.preventDefault();
        run(async () => {
            state.settings = await api('settings', formData(e.target));
            notice('Branding saved.');
        });
    };
    $('#pc-woo-search').onclick = () => run(async () => {
        const found = await api('woo_search', {
            search: $('#pc-woo-query').value
        });
        $('#pc-woo-results').innerHTML = found.map(p => `<p>${esc(p.name)} <button data-woo="${p.id}">Import #${p.id}</button></p>`).join('') || '<p>No published products found.</p>';
    });
    run(async () => {
        state = await api('state');
        fill($('#pc-brand'), state.settings);
        render();
        review();
    });
})();
