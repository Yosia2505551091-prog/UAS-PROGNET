/* ==========================================================
   Admin: kelola klasemen (round dan hasil lomba)
   Data lewat /api/standings (AdminController::standingsList/standingsMutate).
   Setiap perubahan dikirim ke server; server membalas dengan data terbaru
   dan halaman digambar ulang dari data itu.
   ========================================================== */

(function () {
    'use strict';

    var ROOT = document.querySelector('main.admin');
    var API = ROOT.dataset.api;
    var LOGIN = ROOT.dataset.login;
    var csrf = '';

    var rounds = [];    // [{id, no, name, sprint, trackId, track, scored}]
    var tracks = [];    // [{id, grand_prix, circuit}]
    var drivers = [];   // [{id, no, name, teamKey, team}]  pembalap full time
    var results = {};   // {roundId: {entryId: points}}
    var table = { pos: [], pole: [0, 0], fl: [0, 0] };   // [feature, sprint] per kategori

    function $(id) { return document.getElementById(id); }

    function esc(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    /* ---------- Server ---------- */

    function request(method, body) {
        var options = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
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
        if (data.rounds) rounds = data.rounds;
        if (data.tracks) tracks = data.tracks;
        if (data.drivers) drivers = data.drivers;
        if (data.results) results = data.results;
        if (data.points) {
            table = { pos: [], pole: [0, 0], fl: [0, 0] };
            data.points.forEach(function (p) {
                if (p.is_position) table.pos[parseInt(p.label, 10)] = [p.feature_points, p.sprint_points];
                else if (p.label === 'Pole Position') table.pole = [p.feature_points, p.sprint_points];
                else table.fl = [p.feature_points, p.sprint_points];
            });
        }
    }

    function findRound(id) {
        return rounds.filter(function (r) { return r.id === id; })[0];
    }

    /* ---------- Toast ---------- */

    var toastTimer = null;
    function showToast(message) {
        clearTimeout(toastTimer);
        $('toastMsg').textContent = message;
        $('toastAction').hidden = true;
        $('toast').classList.add('show');
        toastTimer = setTimeout(function () { $('toast').classList.remove('show'); }, 3500);
    }

    /* ==========================================================
       Daftar round
       ========================================================== */

    var flashId = null;

    function renderRounds() {
        var total = drivers.length;
        $('roundsBody').innerHTML = rounds.map(function (r, i) {
            var done = r.scored === 0
                ? '<span class="badge pending">No results yet</span>'
                : '<span class="badge done">' + r.scored + ' / ' + total + ' drivers</span>';
            var name = esc(r.name);
            return '<tr data-id="' + r.id + '">' +
                '<td>' + (i + 1) + '</td>' +
                '<td class="driver-name">' + name +
                (r.sprint ? ' <span class="badge sprint-badge">Sprint</span>' : '') + '</td>' +
                '<td>' + (r.track ? esc(r.track) : '<span class="muted">—</span>') + '</td>' +
                '<td>' + done + '</td>' +
                '<td><div class="row-actions">' +
                '<button type="button" class="row-btn" data-action="results" data-id="' + r.id + '" aria-label="Enter results for ' + name + '">Results</button>' +
                '<button type="button" class="row-btn" data-action="edit" data-id="' + r.id + '" aria-label="Edit ' + name + '">Edit</button>' +
                '<button type="button" class="row-btn" data-action="up" data-id="' + r.id + '" aria-label="Move ' + name + ' up"' + (i === 0 ? ' disabled' : '') + '>↑</button>' +
                '<button type="button" class="row-btn" data-action="down" data-id="' + r.id + '" aria-label="Move ' + name + ' down"' + (i === rounds.length - 1 ? ' disabled' : '') + '>↓</button>' +
                '<button type="button" class="row-btn danger" data-action="delete" data-id="' + r.id + '" aria-label="Delete ' + name + '">Delete</button>' +
                '</div></td></tr>';
        }).join('');

        $('roundsScroll').hidden = rounds.length === 0;
        $('roundsEmpty').hidden = rounds.length !== 0;

        var gp = rounds.filter(function (r) { return !r.sprint; }).length;
        var sp = rounds.length - gp;
        $('roundsSummary').textContent = rounds.length + (rounds.length === 1 ? ' round' : ' rounds') +
            ' (' + gp + ' Grand Prix, ' + sp + (sp === 1 ? ' sprint' : ' sprints') + ').';

        if (flashId !== null) {
            var row = $('roundsBody').querySelector('tr[data-id="' + flashId + '"]');
            if (row) {
                row.classList.add('flash');
                row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }
            flashId = null;
        }
    }

    function fillTracks() {
        $('r-track').innerHTML = '<option value="">— Not decided —</option>' + tracks.map(function (t) {
            return '<option value="' + t.id + '">' + esc(t.grand_prix) + ' — ' + esc(t.circuit) + '</option>';
        }).join('');
    }

    /* Menutup dialog saat klik latar gelap */
    ['roundDialog', 'resultsDialog', 'roundDeleteDialog'].forEach(function (id) {
        var dlg = $(id);
        dlg.addEventListener('click', function (e) { if (e.target === dlg) dlg.close(); });
    });

    /* ==========================================================
       Tambah / ubah round
       ========================================================== */

    var editingId = null;
    var roundFields = { name: 'e-rname', track: 'e-rtrack', form: 'e-rform' };

    function clearRoundErrors() {
        Object.keys(roundFields).forEach(function (k) { $(roundFields[k]).textContent = ''; });
        $('r-name').removeAttribute('aria-invalid');
    }

    function showRoundErrors(errors) {
        Object.keys(errors).forEach(function (k) {
            var el = $(roundFields[k] || 'e-rform');
            el.textContent = errors[k];
        });
        if (errors.name) {
            $('r-name').setAttribute('aria-invalid', 'true');
            $('r-name').focus();
        }
    }

    function openRoundForm(round) {
        editingId = round ? round.id : null;
        clearRoundErrors();
        $('roundDialogTitle').textContent = round ? 'Edit round' : 'Add round';
        $('r-name').value = round ? round.name : '';
        $('r-type').value = round && round.sprint ? '1' : '0';
        $('r-track').value = round && round.trackId ? String(round.trackId) : '';
        $('roundDialog').showModal();
        $('r-name').focus();
    }

    $('addRoundBtn').addEventListener('click', function () { openRoundForm(null); });
    $('roundCancel').addEventListener('click', function () { $('roundDialog').close(); });

    $('roundForm').addEventListener('submit', function (event) {
        event.preventDefault();
        clearRoundErrors();

        var name = $('r-name').value.trim();
        if (!name) {
            showRoundErrors({ name: 'Enter the round name, e.g. "Monaco" or "Monaco Sprint".' });
            return;
        }
        var payload = {
            action: editingId === null ? 'add_round' : 'update_round',
            id: editingId,
            name: name,
            sprint: $('r-type').value === '1',
            trackId: $('r-track').value === '' ? null : parseInt($('r-track').value, 10)
        };

        $('roundSave').disabled = true;
        request('POST', payload).then(function (data) {
            applyData(data);
            flashId = data.id;
            $('roundDialog').close();
            renderRounds();
            if (editingId === null) {
                showToast('Round added. Now enter its results.');
                openResults(data.id);
            } else {
                showToast('Round saved.');
            }
        }).catch(function (err) {
            if (err.errors && Object.keys(err.errors).length) showRoundErrors(err.errors);
            else showRoundErrors({ form: err.message });
        }).then(function () {
            $('roundSave').disabled = false;
        });
    });

    /* ==========================================================
       Hasil lomba
       ========================================================== */

    var resultsRound = null;

    /** Poin dari posisi + pole + fastest lap, memakai tabel poin dari server. */
    function computePoints(pos, pole, fl) {
        var col = resultsRound.sprint ? 1 : 0;
        var p = pos && table.pos[pos] ? table.pos[pos][col] : 0;
        return p + (pole ? table.pole[col] : 0) + (fl ? table.fl[col] : 0);
    }

    function positionOptions() {
        var html = '<option value="">—</option>';
        for (var i = 1; i <= drivers.length; i++) html += '<option value="' + i + '">' + i + '</option>';
        return html;
    }

    function openResults(roundId) {
        var round = findRound(roundId);
        if (!round) return;
        resultsRound = round;
        var saved = results[roundId] || {};

        $('resultsTitle').textContent = 'Results — ' + round.name + (round.sprint ? ' (sprint points)' : '');
        $('resultsWarn').textContent = '';

        var opts = positionOptions();
        $('resultsBody').innerHTML = drivers.map(function (d) {
            var has = Object.prototype.hasOwnProperty.call(saved, d.id);
            return '<tr class="' + esc(d.teamKey) + '" data-entry="' + d.id + '">' +
                '<td>' + d.no + '</td>' +
                '<td class="driver-name">' + esc(d.name) + '<span class="res-team">' + esc(d.team) + '</span></td>' +
                '<td><select class="input res-pos" aria-label="Finishing position of ' + esc(d.name) + '">' + opts + '</select></td>' +
                '<td><input type="checkbox" class="res-pole" aria-label="Pole position: ' + esc(d.name) + '"></td>' +
                '<td><input type="checkbox" class="res-fl" aria-label="Fastest lap: ' + esc(d.name) + '"></td>' +
                '<td><input class="input res-points" type="number" min="0" max="60" inputmode="numeric" value="' +
                (has ? saved[d.id] : '') + '" aria-label="Points of ' + esc(d.name) + '"></td></tr>';
        }).join('');

        updateSum();
        $('resultsDialog').showModal();
    }

    function updateSum() {
        var filled = 0, sum = 0, positions = {}, dup = false;
        Array.prototype.forEach.call($('resultsBody').querySelectorAll('tr'), function (tr) {
            var v = tr.querySelector('.res-points').value;
            if (v !== '') { filled++; sum += parseInt(v, 10) || 0; }
            var pos = tr.querySelector('.res-pos').value;
            if (pos) { if (positions[pos]) dup = true; positions[pos] = true; }
        });
        $('resultsSum').textContent = filled + ' of ' + drivers.length + ' drivers have a result · ' + sum + ' points in total.';
        $('resultsWarn').textContent = dup ? 'Two drivers have the same finishing position.' : '';
    }

    // Posisi / pole / fastest lap mengisi poin otomatis; poin tetap bisa diketik langsung.
    $('resultsBody').addEventListener('change', function (e) {
        var tr = e.target.closest('tr');
        if (!tr) return;
        if (e.target.matches('.res-pos, .res-pole, .res-fl')) {
            var pos = parseInt(tr.querySelector('.res-pos').value, 10) || 0;
            var pole = tr.querySelector('.res-pole').checked;
            var fl = tr.querySelector('.res-fl').checked;
            if (pos || pole || fl) {
                tr.querySelector('.res-points').value = computePoints(pos, pole, fl);
            } else {
                tr.querySelector('.res-points').value = '';
            }
        }
        updateSum();
    });
    $('resultsBody').addEventListener('input', function (e) {
        if (e.target.matches('.res-points')) updateSum();
    });

    $('resultsClear').addEventListener('click', function () {
        Array.prototype.forEach.call($('resultsBody').querySelectorAll('tr'), function (tr) {
            tr.querySelector('.res-pos').value = '';
            tr.querySelector('.res-pole').checked = false;
            tr.querySelector('.res-fl').checked = false;
            tr.querySelector('.res-points').value = '';
        });
        updateSum();
    });
    $('resultsCancel').addEventListener('click', function () { $('resultsDialog').close(); });

    $('resultsForm').addEventListener('submit', function (event) {
        event.preventDefault();

        var list = [], bad = null;
        Array.prototype.forEach.call($('resultsBody').querySelectorAll('tr'), function (tr) {
            var input = tr.querySelector('.res-points');
            if (input.value === '') return;
            var n = Number(input.value);
            if (!/^\d+$/.test(input.value.trim()) || n > 60) { bad = bad || input; return; }
            list.push({ entry_id: parseInt(tr.dataset.entry, 10), points: n });
        });
        if (bad) {
            $('resultsWarn').textContent = 'Points must be whole numbers from 0 to 60.';
            bad.focus();
            return;
        }

        $('resultsSave').disabled = true;
        request('POST', { action: 'save_results', id: resultsRound.id, results: list }).then(function (data) {
            applyData(data);
            flashId = data.id;
            $('resultsDialog').close();
            renderRounds();
            showToast('Results saved. The Standings page is up to date.');
        }).catch(function (err) {
            $('resultsWarn').textContent = (err.errors && err.errors.form) || err.message;
        }).then(function () {
            $('resultsSave').disabled = false;
        });
    });

    /* ==========================================================
       Aksi pada baris: results, edit, geser, hapus
       ========================================================== */

    var deletingId = null;

    $('roundsBody').addEventListener('click', function (event) {
        var btn = event.target.closest('button[data-action]');
        if (!btn || btn.disabled) return;
        var id = parseInt(btn.dataset.id, 10);
        var round = findRound(id);
        if (!round) return;

        switch (btn.dataset.action) {
            case 'results': openResults(id); break;
            case 'edit': openRoundForm(round); break;
            case 'up':
            case 'down':
                request('POST', { action: 'move_round', id: id, dir: btn.dataset.action === 'up' ? -1 : 1 }).then(function (data) {
                    applyData(data);
                    flashId = id;
                    renderRounds();
                }).catch(function (err) { showToast(err.message); });
                break;
            case 'delete':
                deletingId = id;
                $('roundDeleteText').textContent = round.scored > 0
                    ? 'Delete "' + round.name + '"? Its ' + round.scored + ' driver results will be deleted too, and the championship points will change.'
                    : 'Delete "' + round.name + '"?';
                $('roundDeleteDialog').showModal();
                break;
        }
    });

    $('roundDeleteCancel').addEventListener('click', function () { $('roundDeleteDialog').close(); });
    $('roundDeleteConfirm').addEventListener('click', function () {
        var id = deletingId;
        $('roundDeleteConfirm').disabled = true;
        request('POST', { action: 'delete_round', id: id }).then(function (data) {
            applyData(data);
            $('roundDeleteDialog').close();
            renderRounds();
            showToast('Round deleted.');
        }).catch(function (err) {
            $('roundDeleteDialog').close();
            showToast(err.message);
        }).then(function () {
            $('roundDeleteConfirm').disabled = false;
        });
    });

    /* ---------- Go ---------- */

    request('GET').then(function (data) {
        applyData(data);
        fillTracks();
        $('addRoundBtn').disabled = false;
        renderRounds();
    }).catch(function (err) {
        $('roundsSummary').textContent = 'Could not load the standings data. ' + err.message;
    });
})();
