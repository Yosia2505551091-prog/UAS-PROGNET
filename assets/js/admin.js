/* ==========================================================
   Admin dashboard
   Data diambil dan disimpan lewat /api/drivers (AdminController::apiList/apiMutate: sesi PHP + MySQL).
   Pencarian, filter tim, dan tab dikerjakan di browser dari daftar
   yang dimuat; setiap tambah/ubah/hapus dikirim ke server, lalu
   daftar diganti dengan versi terbaru dari server.
   ========================================================== */

(function () {
    'use strict';

    var ROOT = document.querySelector('main.admin');
    var API = ROOT.dataset.api;
    var LOGIN = ROOT.dataset.login;
    var csrf = '';

    /* ==========================================================
       Reference data (diisi dari server)
       ========================================================== */

    var TEAMS = [];       // [{key, name, engine}]  key = kelas CSS yang mewarnai baris
    var TEAM = {};
    var countries = [];   // [{code, name}]
    var drivers = [];     // [{id, kind, teamKey, no, name, flag, nat, status, wiki}]

    var STATUSES = {
        ft: ['First', 'Second'],
        res: ['Reserve']
    };

    var KIND_LABEL = {
        ft: { singular: 'full-time driver', plural: 'full-time drivers', list: 'Full Time Entries' },
        res: { singular: 'reserve driver', plural: 'reserve drivers', list: 'Reserves Entries' }
    };

    /* ==========================================================
       Server calls
       ========================================================== */

    function request(method, body) {
        var options = {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        };
        if (body) {
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = csrf;
            options.body = JSON.stringify(body);
        }
        return fetch(API, options).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (res.status === 401) {
                    window.location.href = LOGIN;
                    throw new Error('Signed out.');
                }
                if (!res.ok) {
                    var err = new Error(data.error || 'Something went wrong (' + res.status + ').');
                    err.errors = data.errors || {};
                    throw err;
                }
                return data;
            });
        });
    }

    function applyData(data) {
        if (data.csrf) csrf = data.csrf;
        if (data.teams) {
            TEAMS = data.teams;
            TEAM = {};
            TEAMS.forEach(function (t) { TEAM[t.key] = t; });
        }
        if (data.countries) countries = data.countries;
        if (data.drivers) drivers = data.drivers;
    }

    function findDriver(id) {
        return drivers.find(function (d) { return d.id === id; });
    }

    /* ==========================================================
       Helpers and element refs
       ========================================================== */

    function $(id) { return document.getElementById(id); }

    function esc(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    var els = {
        tabs: Array.prototype.slice.call(document.querySelectorAll('.tab')),
        search: $('search'), teamFilter: $('teamFilter'), addBtn: $('addBtn'),
        thead: $('thead'), tbody: $('tbody'), tableScroll: $('tableScroll'),
        empty: $('empty'), emptyText: $('emptyText'), emptyAction: $('emptyAction'),
        resultCount: $('resultCount'),
        dialog: $('driverDialog'), form: $('driverForm'), dialogTitle: $('driverDialogTitle'),
        no: $('f-no'), name: $('f-name'), wiki: $('f-wiki'), nat: $('f-nat'), team: $('f-team'),
        engine: $('f-engine'), engineField: $('engineField'), status: $('f-status'),
        flagPreview: $('flagPreview'), saveBtn: $('saveBtn'),
        delDialog: $('deleteDialog'), delText: $('deleteText'), delConfirm: $('deleteConfirm'),
        toast: $('toast'), toastMsg: $('toastMsg'), toastAction: $('toastAction')
    };

    var state = {
        tab: 'ft',
        query: '',
        team: 'all',
        editingId: null,
        deletingId: null,
        flashId: null
    };

    /* ==========================================================
       Rendering
       ========================================================== */

    function matches(d) {
        if (d.kind !== state.tab) return false;
        if (state.team !== 'all' && d.teamKey !== state.team) return false;
        if (!state.query) return true;
        var haystack = [d.no, d.name, d.nat, TEAM[d.teamKey].name, d.status].join(' ').toLowerCase();
        return haystack.indexOf(state.query) !== -1;
    }

    function statusBadgeClass(status) {
        if (status === 'First') return 'first';
        if (status === 'Second') return 'second';
        return 'reserve-badge';
    }

    function renderHead() {
        var cols = ['No', 'Driver', 'Nationality', 'Team'];
        if (state.tab === 'ft') cols.push('Engine');
        cols.push('Status', 'Actions');
        els.thead.innerHTML = '<tr>' + cols.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr>';
    }

    function rowHtml(d) {
        var team = TEAM[d.teamKey];
        var name = esc(d.name);
        return '<tr class="' + esc(d.teamKey) + '" data-id="' + d.id + '">' +
            '<td>' + esc(d.no) + '</td>' +
            '<td class="driver-name">' + name + '</td>' +
            '<td><span class="nat-cell"><img class="flag" src="https://flagcdn.com/w20/' + esc(d.flag) +
            '.png" alt="">' + esc(d.nat) + '</span></td>' +
            '<td>' + esc(team.name) + '</td>' +
            (state.tab === 'ft' ? '<td>' + esc(team.engine) + '</td>' : '') +
            '<td><span class="badge ' + statusBadgeClass(d.status) + '">' + esc(d.status) + '</span></td>' +
            '<td><div class="row-actions">' +
            '<button type="button" class="row-btn" data-action="edit" data-id="' + d.id +
            '" aria-label="Edit ' + name + '">Edit</button>' +
            '<button type="button" class="row-btn danger" data-action="delete" data-id="' + d.id +
            '" aria-label="Delete ' + name + '">Delete</button>' +
            '</div></td></tr>';
    }

    function render() {
        var kindLabel = KIND_LABEL[state.tab];
        var inTab = drivers.filter(function (d) { return d.kind === state.tab; });
        var visible = drivers.filter(matches);

        // Tab counts
        $('count-ft').textContent = drivers.filter(function (d) { return d.kind === 'ft'; }).length;
        $('count-res').textContent = drivers.filter(function (d) { return d.kind === 'res'; }).length;

        els.addBtn.textContent = 'Add ' + kindLabel.singular;
        renderHead();
        els.tbody.innerHTML = visible.map(rowHtml).join('');

        var filtered = state.query || state.team !== 'all';
        els.tableScroll.hidden = visible.length === 0;
        els.empty.hidden = visible.length !== 0;

        if (visible.length === 0) {
            if (filtered) {
                els.emptyText.textContent = 'No ' + kindLabel.plural + ' match your search or filter.';
                els.emptyAction.textContent = 'Clear search and filter';
                els.emptyAction.dataset.mode = 'clear';
            } else {
                els.emptyText.textContent = 'There are no ' + kindLabel.plural + ' yet.';
                els.emptyAction.textContent = 'Add ' + kindLabel.singular;
                els.emptyAction.dataset.mode = 'add';
            }
        }

        els.resultCount.textContent = filtered
            ? 'Showing ' + visible.length + ' of ' + inTab.length + ' ' + kindLabel.plural + '.'
            : inTab.length + ' ' + kindLabel.plural + ' in ' + kindLabel.list + '.';

        // One-off highlight for the row that was just added or edited
        if (state.flashId !== null) {
            var row = els.tbody.querySelector('tr[data-id="' + state.flashId + '"]');
            if (row) {
                row.classList.add('flash');
                row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
            state.flashId = null;
        }
    }

    function renderTabs() {
        els.tabs.forEach(function (tab) {
            var selected = tab.dataset.kind === state.tab;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
        });
        $('panel').setAttribute('aria-labelledby', 'tab-' + state.tab);
    }

    /* ==========================================================
       Filters and tabs
       ========================================================== */

    els.search.addEventListener('input', function () {
        state.query = els.search.value.toLowerCase().trim();
        render();
    });

    els.teamFilter.addEventListener('change', function () {
        state.team = els.teamFilter.value;
        render();
    });

    function selectTab(kind) {
        state.tab = kind;
        renderTabs();
        render();
    }

    els.tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab.dataset.kind); });
        tab.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            var next = els.tabs[(i + (e.key === 'ArrowRight' ? 1 : els.tabs.length - 1)) % els.tabs.length];
            selectTab(next.dataset.kind);
            next.focus();
        });
    });

    function clearFilters() {
        state.query = '';
        state.team = 'all';
        els.search.value = '';
        els.teamFilter.value = 'all';
    }

    els.emptyAction.addEventListener('click', function () {
        if (els.emptyAction.dataset.mode === 'add') {
            openForm(null);
        } else {
            clearFilters();
            render();
            els.search.focus();
        }
    });

    /* ==========================================================
       Add / edit form
       ========================================================== */

    function fillSelects() {
        els.teamFilter.innerHTML = '<option value="all">All teams</option>' +
            TEAMS.map(function (t) { return '<option value="' + esc(t.key) + '">' + esc(t.name) + '</option>'; }).join('');

        els.nat.innerHTML = countries.map(function (c) {
            return '<option value="' + esc(c.code) + '">' + esc(c.name) + '</option>';
        }).join('');

        els.team.innerHTML = TEAMS.map(function (t) {
            return '<option value="' + esc(t.key) + '">' + esc(t.name) + '</option>';
        }).join('');
    }

    function updateFlagPreview() {
        els.flagPreview.src = 'https://flagcdn.com/w40/' + els.nat.value + '.png';
    }

    function updateEngine() {
        els.engine.value = TEAM[els.team.value] ? TEAM[els.team.value].engine : '';
    }

    els.nat.addEventListener('change', updateFlagPreview);
    els.team.addEventListener('change', updateEngine);

    var fieldMap = {
        no: { input: els.no, error: $('e-no') },
        name: { input: els.name, error: $('e-name') },
        wiki: { input: els.wiki, error: $('e-wiki') },
        status: { input: els.status, error: $('e-status') }
    };

    function clearErrors() {
        Object.keys(fieldMap).forEach(function (key) {
            fieldMap[key].error.textContent = '';
            fieldMap[key].input.removeAttribute('aria-invalid');
        });
    }

    // Tampilkan error per field; error tanpa field di form (team, nat, form) jadi toast.
    // Mengembalikan true bila ada error.
    function showErrors(errors) {
        var firstInvalid = null;
        var extra = [];
        Object.keys(errors).forEach(function (key) {
            if (fieldMap[key]) {
                fieldMap[key].error.textContent = errors[key];
                fieldMap[key].input.setAttribute('aria-invalid', 'true');
            } else {
                extra.push(errors[key]);
            }
        });
        ['no', 'status', 'name', 'wiki'].some(function (key) {
            if (errors[key]) { firstInvalid = fieldMap[key].input; return true; }
            return false;
        });
        if (extra.length) showToast(extra[0]);
        if (firstInvalid) firstInvalid.focus();
        return firstInvalid !== null || extra.length > 0;
    }

    function openForm(driver) {
        var kind = driver ? driver.kind : state.tab;
        state.editingId = driver ? driver.id : null;
        clearErrors();

        els.dialogTitle.textContent = driver
            ? 'Edit ' + driver.name
            : 'Add ' + KIND_LABEL[kind].singular;

        els.status.innerHTML = STATUSES[kind].map(function (s) {
            return '<option value="' + s + '">' + s + '</option>';
        }).join('');
        els.engineField.hidden = kind !== 'ft';

        els.no.value = driver ? driver.no : '';
        els.name.value = driver ? driver.name : '';
        els.wiki.value = driver ? driver.wiki : '';
        els.nat.value = driver ? driver.flag : countries[0].code;
        els.team.value = driver ? driver.teamKey : TEAMS[0].key;
        els.status.value = driver ? driver.status : STATUSES[kind][0];
        updateFlagPreview();
        updateEngine();

        els.dialog.dataset.kind = kind;
        els.dialog.showModal();
        els.name.focus();
    }

    // Pemeriksaan cepat di browser; server memeriksa ulang semuanya.
    function validateForm(kind) {
        var errors = {};
        var no = parseInt(els.no.value, 10);
        var name = els.name.value.trim();
        var wiki = els.wiki.value.trim();

        if (!els.no.value.trim() || isNaN(no) || no < 1 || no > 99) {
            errors.no = 'Enter a number from 1 to 99.';
        }
        if (!name) {
            errors.name = 'Enter the driver\'s name.';
        }
        if (wiki && !/^https?:\/\/\S+$/i.test(wiki)) {
            errors.wiki = 'Enter a full link that starts with http:// or https://.';
        }

        if (kind === 'ft') {
            // Race numbers are unique across the full-time grid
            var clash = drivers.find(function (d) {
                return d.kind === 'ft' && d.id !== state.editingId && parseInt(d.no, 10) === no;
            });
            if (!errors.no && clash) {
                errors.no = 'Number ' + no + ' already belongs to ' + clash.name + '.';
            }
        }
        return errors;
    }

    function setSaving(saving) {
        els.saveBtn.disabled = saving;
        els.saveBtn.textContent = saving ? 'Saving…' : 'Save driver';
    }

    els.form.addEventListener('submit', function (event) {
        event.preventDefault();
        var kind = els.dialog.dataset.kind;
        clearErrors();
        if (showErrors(validateForm(kind))) return;

        var editing = state.editingId !== null;
        var payload = {
            action: editing ? 'update' : 'create',
            kind: kind,
            teamKey: els.team.value,
            no: String(parseInt(els.no.value, 10)),
            name: els.name.value.trim(),
            wiki: els.wiki.value.trim(),
            flag: els.nat.value,
            status: els.status.value
        };
        if (editing) payload.id = state.editingId;

        setSaving(true);
        request('POST', payload).then(function (data) {
            applyData(data);

            // Make sure the person can see the row they just changed
            state.tab = kind;
            clearFilters();
            state.flashId = data.id;
            els.dialog.close();
            renderTabs();
            render();
            showToast(payload.name + (editing ? ' saved.' : ' added.'));
        }).catch(function (err) {
            if (err.errors && Object.keys(err.errors).length) {
                showErrors(err.errors);
            } else {
                showToast(err.message);
            }
        }).then(function () {
            setSaving(false);
        });
    });

    els.addBtn.addEventListener('click', function () { openForm(null); });
    $('cancelBtn').addEventListener('click', function () { els.dialog.close(); });

    // Clicking the dimmed backdrop closes a dialog
    [els.dialog, els.delDialog].forEach(function (dlg) {
        dlg.addEventListener('click', function (e) {
            if (e.target === dlg) dlg.close();
        });
    });

    /* ==========================================================
       Row actions: edit and delete (with undo)
       ========================================================== */

    els.tbody.addEventListener('click', function (event) {
        var btn = event.target.closest('button[data-action]');
        if (!btn) return;
        var id = parseInt(btn.dataset.id, 10);
        var driver = findDriver(id);
        if (!driver) return;

        if (btn.dataset.action === 'edit') {
            openForm(driver);
        } else {
            state.deletingId = id;
            els.delText.textContent = 'This removes ' + driver.name + ' from ' +
                KIND_LABEL[driver.kind].list + '. You can undo it right after.';
            $('deleteTitle').textContent = 'Delete ' + driver.name + '?';
            els.delDialog.showModal();
            $('deleteCancel').focus();
        }
    });

    $('deleteCancel').addEventListener('click', function () { els.delDialog.close(); });

    // Undo = buat entri yang sama lagi (id baru, data sama)
    function restoreDriver(snapshot) {
        return request('POST', {
            action: 'create',
            kind: snapshot.kind,
            teamKey: snapshot.teamKey,
            no: snapshot.no,
            name: snapshot.name,
            wiki: snapshot.wiki,
            flag: snapshot.flag,
            status: snapshot.status
        }).then(function (data) {
            applyData(data);
            state.flashId = data.id;
            state.tab = snapshot.kind;
            renderTabs();
            render();
            showToast(snapshot.name + ' restored.');
        }).catch(function (err) {
            showToast('Could not restore ' + snapshot.name + ': ' + err.message);
        });
    }

    els.delConfirm.addEventListener('click', function () {
        var driver = findDriver(state.deletingId);
        if (!driver) { els.delDialog.close(); return; }
        var snapshot = Object.assign({}, driver);

        els.delConfirm.disabled = true;
        request('POST', { action: 'delete', id: driver.id }).then(function (data) {
            applyData(data);
            els.delDialog.close();
            render();
            showToast(snapshot.name + ' deleted.', {
                label: 'Undo',
                onClick: function () { restoreDriver(snapshot); }
            });
        }).catch(function (err) {
            els.delDialog.close();
            showToast(err.message);
        }).then(function () {
            els.delConfirm.disabled = false;
        });
    });

    /* ==========================================================
       Toast
       ========================================================== */

    var toastTimer = null;
    var toastHandler = null;

    function showToast(message, action) {
        clearTimeout(toastTimer);
        els.toastMsg.textContent = message;
        toastHandler = action ? action.onClick : null;
        els.toastAction.hidden = !action;
        if (action) els.toastAction.textContent = action.label;
        els.toast.classList.add('show');
        toastTimer = setTimeout(hideToast, action ? 7000 : 3500);
    }

    function hideToast() {
        els.toast.classList.remove('show');
        toastHandler = null;
    }

    els.toastAction.addEventListener('click', function () {
        var handler = toastHandler;
        hideToast();
        if (handler) handler();
    });

    /* ---------- Go ---------- */

    renderTabs();
    els.addBtn.disabled = true;

    request('GET').then(function (data) {
        applyData(data);
        fillSelects();
        els.addBtn.disabled = false;
        render();
    }).catch(function (err) {
        els.resultCount.textContent = 'Could not load the driver list. ' + err.message;
    });
})();
