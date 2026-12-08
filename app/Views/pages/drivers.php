<?php
/**
 * Halaman daftar pembalap: Full Time Entries atau Reserves.
 *
 * @var int    $year
 * @var string $list 'fulltime' atau 'reserves'
 * @var array  $rows baris dari Entry::fulltime() atau Entry::reserves()
 */
if ($list === 'fulltime'):
?>
    <h1>🏎️ Formula 1 World Championship <?= $year ?></h1>

    <h2>Full Time Entries</h2>
    <table class="fulltime-table">
        <thead>
            <tr>
                <th>No</th>
                <th>Driver</th>
                <th>Nationality</th>
                <th>Team</th>
                <th>Engine</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
<?php foreach ($rows as $r): ?>
            <tr class="<?= e($r['team_slug']) ?>">
                <td><?= (int) $r['car_number'] ?></td>
                <td class="driver-name"><a class="driver-link" href="<?= safe_url($r['driver_wiki']) ?>"
                        target="_blank" rel="noopener noreferrer"><?= e($r['driver']) ?></a></td>
                <td><span class="nat-cell"><?= flag_img($r['country_code']) ?><?= e($r['nationality']) ?></span></td>
                <td><?= e($r['team']) ?></td>
                <td><?= e($r['engine']) ?></td>
                <td><span class="badge <?= $r['status'] === 'First' ? 'first' : 'second' ?>"><?= e($r['status']) ?></span></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <h1>🏎️ Formula 1 World Championship <?= $year ?></h1>

    <h2>Reserves / Free Practice Entries</h2>
    <table class="reserve-table">
        <thead>
            <tr>
                <th>Team</th>
                <th>No</th>
                <th>Driver</th>
                <th>Nationality</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
<?php foreach ($rows as $r): ?>
            <tr class="<?= e($r['team_slug']) ?>">
                <td><?= e($r['team']) ?></td>
                <td><?= (int) $r['car_number'] ?></td>
                <td class="driver-name"><a class="wiki-link" href="<?= safe_url($r['driver_wiki']) ?>" target="_blank" rel="noopener noreferrer"><?= e($r['driver']) ?></a></td>
                <td><span class="nat-cell"><?= flag_img($r['country_code']) ?><?= e($r['nationality']) ?></span></td>
                <td><span class="badge reserve-badge"><?= e($r['status']) ?></span></td>
            </tr>
<?php endforeach; ?>
<?php if (!$rows): ?>
            <tr><td colspan="5">No reserve drivers yet.</td></tr>
<?php endif; ?>
        </tbody>
    </table>
<?php endif; ?>

