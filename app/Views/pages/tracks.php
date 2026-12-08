<?php
/**
 * @var int   $year
 * @var array $sections [{heading, tracks:[{grand_prix, circuit, wiki_url, length_text}]}]
 */
?>
    <h1>🏁 Formula 1 <?= $year ?> Tracks</h1>

<?php foreach ($sections as $section): ?>
    <h2><?= e($section['heading']) ?></h2>
    <table class="tracks-table">
        <thead>
            <tr>
                <th>Grand Prix</th>
                <th>Circuit</th>
                <th>Track Length (km)</th>
            </tr>
        </thead>
        <tbody>
<?php foreach ($section['tracks'] as $t): ?>
            <tr>
                <td><?= e($t['grand_prix']) ?></td>
                <td><a class="wiki-link" href="<?= safe_url($t['wiki_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($t['circuit']) ?></a></td>
                <td><?= e($t['length_text']) ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>

<?php endforeach; ?>
