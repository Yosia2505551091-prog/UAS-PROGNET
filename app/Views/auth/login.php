<?php
/**
 * @var int    $year
 * @var string $error
 * @var string $notice
 * @var string $username
 * @var bool   $noAdmins
 * @var string $csrfToken
 */
?>
    <main class="login">
        <div class="gantry" aria-hidden="true">
            <span class="light"></span>
            <span class="light"></span>
            <span class="light"></span>
            <span class="light"></span>
            <span class="light"></span>
        </div>

        <div class="login-card">
            <h1>Admin sign in</h1>
            <p class="login-sub">Manage the <?= $year ?> driver lineup.</p>

<?php if ($error !== ''): ?>
            <p class="form-banner error" id="banner" role="alert"><?= e($error) ?></p>
<?php elseif ($notice !== ''): ?>
            <p class="form-banner" id="banner" role="status"><?= e($notice) ?></p>
<?php else: ?>
            <p class="form-banner" id="banner" role="status" hidden></p>
<?php endif; ?>

            <form id="loginForm" method="post" action="<?= e(url('/login')) ?>" novalidate>
                <input type="hidden" name="csrf" value="<?= e($csrfToken) ?>">

                <div class="field">
                    <label for="username">Username</label>
                    <input class="input" id="username" name="username" type="text" autocomplete="username"
                        value="<?= e($username) ?>" maxlength="50" autofocus aria-describedby="username-error">
                    <p class="field-error" id="username-error"></p>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="pw-wrap">
                        <input class="input" id="password" name="password" type="password"
                            autocomplete="current-password" aria-describedby="password-error">
                        <button type="button" class="pw-toggle" id="pwToggle" aria-controls="password"
                            aria-pressed="false">Show</button>
                    </div>
                    <p class="field-error" id="password-error"></p>
                </div>

                <button type="submit" class="btn-admin primary block" id="submitBtn">Sign in</button>
            </form>

<?php if ($noAdmins): ?>
            <p class="login-note">No admin account exists yet. Create one with <code>php tools/create_admin.php</code>.</p>
<?php endif; ?>
            <a class="back-link" href="<?= e(url('/')) ?>">Back to the main page</a>
        </div>
    </main>
