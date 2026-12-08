<?php
/**
 * @var int   $year
 * @var array $rounds          kolom ronde
 * @var array $summary         last_round, grand_prix_count, sprint_count
 * @var array $drivers         klasemen pembalap
 * @var array $constructors    klasemen konstruktor
 * @var array $driverGrid      [entry_id][round_id] => {points, is_top}
 * @var array $constructorGrid [team_id][round_id] => {points, is_top}
 * @var array $pointsSystem    tabel poin
 */
$gp = $summary['grand_prix_count'];
$sp = $summary['sprint_count'];
?>
    <main class="standings">
        <h1>🏎️ Formula 1 World Championship <?= $year ?></h1>
<?php if ($rounds): ?>
        <p class="st-note">Standings after <?= e($summary['last_round']) ?>: <?= $gp ?> Grand Prix<?= $sp > 0 ? " and $sp sprint race" . ($sp === 1 ? '' : 's') : '' ?>. Round scores include sprint, pole position and fastest lap points.</p>
        <p class="st-note"><span class="st-key"></span>Gold marks the highest score of the round. Highlighted red headers are sprint races.</p>

        <h2>Drivers' Championship</h2>
        <div class="table-scroll">
            <table class="standings-table" id="drivers-standings">
                <thead>
                    <?= standings_head('Driver', $rounds) ?>

                </thead>
                <tbody>
<?php foreach ($drivers as $d): ?>
                <tr>
                    <td class="col-pos<?= pos_class((int) $d['position']) ?>"><?= (int) $d['position'] ?></td>
                    <td class="col-name <?= e($d['team_slug']) ?>">
                        <div class="st-name"><span class="st-no"><?= (int) $d['car_number'] ?></span><?= flag_img($d['country_code'], $d['nationality']) ?><a class="driver-link" href="<?= safe_url($d['driver_wiki']) ?>" target="_blank" rel="noopener noreferrer"><?= e($d['driver']) ?></a></div>
                        <div class="st-sub indent"><?= e($d['team']) ?></div>
                    </td>
                    <?= points_cells($rounds, $driverGrid[(int) $d['entry_id']] ?? []) ?>

                    <td class="col-total"><?= (int) $d['total_points'] ?></td>
                </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h2>Constructors' Championship</h2>
        <div class="table-scroll">
            <table class="standings-table" id="constructors-standings">
                <thead>
                    <?= standings_head('Team', $rounds) ?>

                </thead>
                <tbody>
<?php foreach ($constructors as $c): ?>
                <tr>
                    <td class="col-pos<?= pos_class((int) $c['position']) ?>"><?= (int) $c['position'] ?></td>
                    <td class="col-name <?= e($c['team_slug']) ?>">
                        <div class="st-name"><a class="driver-link" href="<?= safe_url($c['team_wiki']) ?>" target="_blank" rel="noopener noreferrer"><?= e($c['team']) ?></a></div>
                        <div class="st-sub">Cars <?= e($c['cars']) ?> &middot; <?= e($c['engine']) ?></div>
                    </td>
                    <?= points_cells($rounds, $constructorGrid[(int) $c['team_id']] ?? []) ?>

                    <td class="col-total"><?= (int) $c['total_points'] ?></td>
                </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
<?php else: ?>
        <p class="st-note">No races have been completed yet.</p>
<?php endif; ?>

        <h2>Points System</h2>
        <details class="points-details">
            <summary>How points are awarded</summary>
            <table class="points-table">
                <thead>
                    <tr><th>Position</th><th>Feature race</th><th>Sprint race</th></tr>
                </thead>
                <tbody>
<?php
$outsideShown = false;
foreach ($pointsSystem as $p):
    // "Outside Top 15" muncul setelah posisi terakhir, sebelum baris bonus
    if (!$outsideShown && !$p['is_position']):
        $outsideShown = true;
?>
                <tr><td>Outside Top 15</td><td>0</td><td>0</td></tr>
<?php endif; ?>
                <tr><td><?= e($p['label']) ?></td><td><?= $p['feature_points'] ?></td><td><?= $p['sprint_points'] ?></td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </details>
    </main>

