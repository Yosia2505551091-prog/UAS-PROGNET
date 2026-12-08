<?php
/**
 * @var int   $year
 * @var array $stats  teams, fulltime_drivers, main_tracks, engine_suppliers
 * @var array $teams  slug, name, engine, wiki_url
 */
?>
    <section class="hero">
        <span class="hero-tag">Season <?= $year ?></span>
        <h1>🏎️ Formula 1 World Championship <?= $year ?></h1>
        <p class="hero-subtitle">
            The complete grid, reserves, and circuits for the <?= $year ?> season — all in one place.
        </p>
        <div class="hero-buttons">
            <a href="<?= e(url('/fulltime')) ?>" class="btn btn-primary">View Full Grid</a>
            <a href="<?= e(url('/tracks')) ?>" class="btn btn-secondary">Explore Tracks</a>
        </div>
    </section>

    <section class="stats">
        <div class="stat-card">
            <h3><?= $stats['teams'] ?></h3>
            <p>Teams</p>
        </div>
        <div class="stat-card">
            <h3><?= $stats['fulltime_drivers'] ?></h3>
            <p>Full Time Drivers</p>
        </div>
        <div class="stat-card">
            <h3><?= $stats['main_tracks'] ?></h3>
            <p>Main Tracks</p>
        </div>
        <div class="stat-card">
            <h3><?= $stats['engine_suppliers'] ?></h3>
            <p>Engine Suppliers</p>
        </div>
    </section>

    <h2>🏁 <?= $year ?> Teams</h2>
    <div class="team-grid">
<?php foreach ($teams as $t): ?>
        <a href="<?= safe_url($t['wiki_url']) ?>" target="_blank" rel="noopener noreferrer" class="team-card <?= e($t['slug']) ?>">
            <h3><?= e($t['name']) ?></h3>
            <p><?= e($t['engine']) ?></p>
        </a>
<?php endforeach; ?>
    </div>

    <h2>🚀 Quick Links</h2>
    <div class="quick-links">
        <a href="<?= e(url('/fulltime')) ?>" class="quick-card">
            <span class="quick-icon">👥</span>
            <h3>Full Time Entries</h3>
            <p>Complete lineup of all <?= $stats['fulltime_drivers'] ?> full-time drivers for the <?= $year ?> season.</p>
        </a>
        <a href="<?= e(url('/reserves')) ?>" class="quick-card">
            <span class="quick-icon">🔄</span>
            <h3>Reserves Entries</h3>
            <p>Reserve and free practice drivers across all teams.</p>
        </a>
        <a href="<?= e(url('/tracks')) ?>" class="quick-card">
            <span class="quick-icon">🏁</span>
            <h3>Tracks</h3>
            <p>Main and bonus circuits with Wikipedia references.</p>
        </a>
        <a href="<?= e(url('/standings')) ?>" class="quick-card">
            <span class="quick-icon">🏆</span>
            <h3>Standings</h3>
            <p>Drivers' and Constructors' championship, round by round.</p>
        </a>
    </div>

