<?php
/**
 * @var string $apiUrl
 * @var string $loginUrl
 */
?>
    <main class="admin" data-api="<?= e($apiUrl) ?>" data-login="<?= e($loginUrl) ?>">
        <h1>🏁 Manage standings</h1>
        <p class="demo-note">Add race rounds and enter the results. The championship tables on the Standings page are recalculated straight away.</p>

        <div class="toolbar">
            <p class="toolbar-note" id="roundsSummary" aria-live="polite">Loading…</p>
            <button type="button" class="btn-admin primary" id="addRoundBtn" disabled>Add round</button>
        </div>

        <div class="table-scroll" id="roundsScroll">
            <table class="admin-table rounds-table">
                <thead>
                    <tr><th>Round</th><th>Name</th><th>Circuit</th><th>Results</th><th>Actions</th></tr>
                </thead>
                <tbody id="roundsBody"></tbody>
            </table>
        </div>
        <div class="empty" id="roundsEmpty" hidden>
            <p>No rounds yet. Add the first race to start the standings.</p>
        </div>
    </main>

    <!-- Add / edit round -->
    <dialog class="modal" id="roundDialog" aria-labelledby="roundDialogTitle">
        <form id="roundForm" novalidate>
            <div class="modal-head">
                <h2 id="roundDialogTitle">Add round</h2>
            </div>
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label for="r-name">Round name</label>
                        <input class="input" id="r-name" type="text" maxlength="60" autocomplete="off" aria-describedby="e-rname">
                        <p class="field-hint">This becomes the column title, e.g. <em>Monaco</em> or <em>Monaco Sprint</em>.</p>
                        <p class="field-error" id="e-rname"></p>
                    </div>
                    <div class="field">
                        <label for="r-type">Type</label>
                        <select class="input" id="r-type">
                            <option value="0">Grand Prix (feature race)</option>
                            <option value="1">Sprint race</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="r-track">Circuit <span class="hint">(optional)</span></label>
                        <select class="input" id="r-track" aria-describedby="e-rtrack"></select>
                        <p class="field-error" id="e-rtrack"></p>
                    </div>
                </div>
                <p class="field-error" id="e-rform"></p>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn-admin" id="roundCancel">Cancel</button>
                <button type="submit" class="btn-admin primary" id="roundSave">Save round</button>
            </div>
        </form>
    </dialog>

    <!-- Results -->
    <dialog class="modal modal-wide" id="resultsDialog" aria-labelledby="resultsTitle">
        <form id="resultsForm" novalidate>
            <div class="modal-head">
                <h2 id="resultsTitle">Results</h2>
            </div>
            <div class="modal-body">
                <p class="results-help">Pick a finishing position (and pole / fastest lap) to fill in the points automatically, or type the points yourself.
                    Leave <strong>Points</strong> empty for a driver who did not take part.</p>
                <div class="table-scroll results-scroll">
                    <table class="admin-table results-table">
                        <thead>
                            <tr><th>No</th><th>Driver</th><th>Finish</th><th>Pole</th><th>Fastest lap</th><th>Points</th></tr>
                        </thead>
                        <tbody id="resultsBody"></tbody>
                    </table>
                </div>
                <p class="results-sum" id="resultsSum" aria-live="polite"></p>
                <p class="field-error" id="resultsWarn"></p>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn-admin" id="resultsClear">Clear all</button>
                <button type="button" class="btn-admin" id="resultsCancel">Cancel</button>
                <button type="submit" class="btn-admin primary" id="resultsSave">Save results</button>
            </div>
        </form>
    </dialog>

    <!-- Delete round -->
    <dialog class="modal" id="roundDeleteDialog" aria-labelledby="roundDeleteTitle">
        <div class="modal-head">
            <h2 id="roundDeleteTitle">Delete round?</h2>
        </div>
        <div class="modal-body">
            <p id="roundDeleteText"></p>
        </div>
        <div class="modal-foot">
            <button type="button" class="btn-admin" id="roundDeleteCancel">Cancel</button>
            <button type="button" class="btn-admin danger" id="roundDeleteConfirm">Delete round</button>
        </div>
    </dialog>

    <div class="toast" id="toast" role="status" aria-live="polite">
        <span id="toastMsg"></span>
        <button type="button" id="toastAction" hidden>Undo</button>
    </div>
