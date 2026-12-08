<?php
/**
 * @var int    $status
 * @var string $message
 */
?>
    <main class="error-page">
        <p class="error-code"><?= (int) $status ?></p>
        <h1><?= $status === 404 ? 'Page not found' : 'Something went wrong' ?></h1>
        <p><?= e($message) ?></p>
        <a class="btn btn-primary" href="<?= e(url('/')) ?>">Back to the main page</a>
    </main>
