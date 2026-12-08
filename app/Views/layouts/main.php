<?php
/**
 * Layout bersama.
 *
 * @var string     $content      isi halaman (sudah dirender)
 * @var array      $meta         title, active, css, js, topbar, footer, admin, section
 * @var array|null $currentAdmin admin yang login (atau null)
 * @var string     $csrfToken    token CSRF untuk form Log out
 * @var int        $seasonYear   tahun musim (untuk footer)
 */
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($meta['title']) ?></title>

    <link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<?php foreach ($meta['css'] as $file): ?>
    <link rel="stylesheet" href="<?= e(asset($file)) ?>">
<?php endforeach; ?>
<?php foreach ($meta['js'] as $file): ?>
    <script src="<?= e(asset($file)) ?>" defer></script>
<?php endforeach; ?>
</head>

<body>
    <header class="site-header<?= $meta['admin'] ? ' admin-header' : '' ?>">
        <div class="header-inner">
<?php if ($meta['admin']): ?>
            <a class="brand" href="<?= e(url('/admin')) ?>">
                <img class="brand-logo" src="<?= e(asset('sipf1.png')) ?>" alt="SIP F1">
                <span class="brand-tag">Admin</span>
            </a>
            <nav aria-label="Admin sections">
                <a href="<?= e(url('/admin')) ?>"<?= $meta['section'] === 'drivers' ? ' class="active" aria-current="page"' : '' ?>>Drivers</a>
                <a href="<?= e(url('/admin/standings')) ?>"<?= $meta['section'] === 'standings' ? ' class="active" aria-current="page"' : '' ?>>Standings</a>
            </nav>
            <div class="header-actions">
                <span class="nav-user" id="navUser">Signed in as <?= e($currentAdmin['username'] ?? '') ?></span>
                <form method="post" action="<?= e(url('/logout')) ?>" class="nav-form">
                    <input type="hidden" name="csrf" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="nav-btn" id="logoutBtn">Log out</button>
                </form>
            </div>
<?php else: ?>
            <a class="brand" href="<?= e(url('/')) ?>">
                <img class="brand-logo" src="<?= e(asset('sipf1.png')) ?>" alt="SIP F1">
            </a>
            <nav aria-label="Main">
<?php foreach (nav_items() as $path => $label): ?>
                <a href="<?= e(url($path)) ?>"<?= $path === $meta['active'] ? ' class="active"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
            </nav>
<?php if ($meta['topbar']): ?>
            <div class="header-actions">
<?php if ($currentAdmin): ?>
                <a class="admin-link" href="<?= e(url('/admin')) ?>">⚙️ Admin dashboard</a>
<?php else: ?>
                <a class="admin-link" href="<?= e(url('/login')) ?>">Sign In</a>
<?php endif; ?>
            </div>
<?php else: ?>
            <div class="header-actions" aria-hidden="true"></div>
<?php endif; ?>
<?php endif; ?>
        </div>
    </header>

<?= $content ?>
<?php if ($meta['footer']): ?>
    <footer>
        <div class="footer-content">
            <div class="footer-brand">
                <span class="footer-logo">🏎️</span>
                <h3>Formula 1 World Championship <?= $seasonYear ?></h3>
                <p>The official grid lineup for the <?= $seasonYear ?> season.</p>
            </div>

            <div class="footer-links">
                <h4>Navigation</h4>
                <ul>
<?php foreach (nav_items() as $path => $label): ?>
                    <li><a href="<?= e(url($path)) ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
                    <li><a href="<?= e(url('/login')) ?>">Sign In</a></li>
                </ul>
            </div>

            <div class="footer-links">
                <h4>Follow</h4>
                <ul>
                    <li><a href="https://www.instagram.com/f1/">Instagram</a></li>
                    <li><a href="https://x.com/F1">Twitter / X</a></li>
                    <li><a href="https://www.youtube.com/@Formula1">YouTube</a></li>
                    <li><a href="https://web.facebook.com/Formula1/">Facebook</a></li>
                    <li><a href="https://www.formula1.com/">Official Web</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>&copy; <?= $seasonYear ?> Formula 1 World Championship. All rights reserved.</p>
            <p>Made with love for F1 fans around the world.</p>
        </div>
    </footer>
<?php endif; ?>
</body>

</html>
