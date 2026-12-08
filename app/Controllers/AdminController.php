<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Admin;
use App\Models\Catalog;
use App\Models\Entry;
use App\Models\Standing;
use App\Models\ValidationException;

/**
 * Semua yang khusus admin: login/logout, dasbor, dan API JSON untuk assets/js/admin.js.
 *
 *   GET  /api/drivers                                  -> {csrf, teams, countries, drivers}
 *   POST /api/drivers {action:'create', kind, teamKey, no, name, wiki, flag, status}
 *   POST /api/drivers {action:'update', id, teamKey, no, name, wiki, flag, status}
 *   POST /api/drivers {action:'delete', id}
 *
 *   GET  /api/standings                                -> {csrf, rounds, tracks, drivers, results, points}
 *   POST /api/standings {action:'add_round'|'update_round'|'delete_round'|'move_round'|'save_results', ...}
 *
 * API wajib login admin; POST wajib header X-CSRF-Token. Error validasi: HTTP 422
 * {error, errors:{field: pesan}}.
 */
final class AdminController extends Controller
{
    /** Hash bcrypt palsu: password_verify tetap berjalan walau username tidak ada, supaya waktu respons tidak membocorkan username. */
    private const DUMMY_HASH = '$2y$10$N4fbluGalts8FK/1CZvQWeio95SGyf5amdbFhONynhI9c0yTCXaH2';

    // ---- Login / logout ---------------------------------------------------

    /** GET /login */
    public function showLogin(): void
    {
        if ($this->admin() !== null) {
            $this->redirect('/admin');
        }

        $notice = $this->query('out') === '1' ? 'You have been signed out.' : '';
        $this->renderLogin('', '', $notice);
    }

    /** POST /login */
    public function login(): void
    {
        if ($this->admin() !== null) {
            $this->redirect('/admin');
        }

        $username = trim((string) $this->input('username', ''));
        $password = (string) $this->input('password', '');

        if (!$this->csrfValid($this->input('csrf'))) {
            $this->renderLogin('Your session expired. Please try again.', $username);
            return;
        }
        if ($this->loginLocked()) {
            $this->renderLogin('Too many failed attempts. Please wait a minute and try again.', $username);
            return;
        }
        if ($username === '' || $password === '') {
            $this->renderLogin('Enter your username and password.', $username);
            return;
        }

        $admin = (strlen($username) <= 50 && strlen($password) <= 1000)
            ? Admin::findByUsername($username)
            : null;
        $hash = $admin['password_hash'] ?? self::DUMMY_HASH;

        if (password_verify($password, $hash) && $admin !== null) {
            if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                Admin::updateHash((int) $admin['id'], password_hash($password, PASSWORD_DEFAULT));
            }
            Admin::touchLogin((int) $admin['id']);
            $this->signIn((int) $admin['id'], (string) $admin['username']);
            $this->redirect('/admin');
        }

        $this->recordLoginFailure();
        usleep(300000);
        $this->renderLogin('Invalid username or password.', $username);
    }

    /** POST /logout (hanya POST + token CSRF, supaya tidak bisa dipicu dari situs lain) */
    public function logout(): void
    {
        if (!$this->csrfValid($this->input('csrf'))) {
            $this->redirect($this->admin() !== null ? '/admin' : '/');
        }

        $this->signOut();
        $this->redirect('/login?out=1');
    }

    private function renderLogin(string $error, string $username, string $notice = ''): void
    {
        $year = Catalog::year();

        $this->render('auth/login', [
            'year'     => $year,
            'error'    => $error,
            'notice'   => $notice,
            'username' => $username,
            'noAdmins' => Admin::count() === 0,
        ], [
            'title'   => "Formula 1 $year — Admin Sign In",
            'css'     => ['admin.css'],
            'js'      => ['login.js'],
            'topbar'  => false,
            'footer'  => false,
            'nocache' => true,
        ]);
    }

    // ---- Dasbor -----------------------------------------------------------

    /** GET /admin : dasbor pembalap (datanya dimuat admin.js lewat /api/drivers) */
    public function dashboard(): void
    {
        $this->requireAdmin();
        $year = Catalog::year();

        $this->render('admin/dashboard', [
            'apiUrl'   => url('/api/drivers'),
            'loginUrl' => url('/login'),
        ], [
            'title'  => "Formula 1 $year — Admin Dashboard",
            'active' => '/admin',
            'css'    => ['admin.css'],
            'js'     => ['admin.js'],
            'admin'  => true,
            'section' => 'drivers',
            'topbar' => false,
            'footer' => false,
        ]);
    }

    /** GET /admin/standings : kelola round dan hasil lomba (datanya dimuat admin-standings.js) */
    public function standingsPage(): void
    {
        $this->requireAdmin();
        $year = Catalog::year();

        $this->render('admin/standings', [
            'apiUrl'   => url('/api/standings'),
            'loginUrl' => url('/login'),
        ], [
            'title'   => "Formula 1 $year — Manage Standings",
            'active'  => '/admin',
            'css'     => ['admin.css'],
            'js'      => ['admin-standings.js'],
            'admin'   => true,
            'section' => 'standings',
            'topbar'  => false,
            'footer'  => false,
        ]);
    }

    // ---- API JSON ---------------------------------------------------------

    /** GET /api/drivers */
    public function apiList(): void
    {
        $this->guardApi();

        $this->json([
            'csrf'      => $this->csrfToken(),
            'teams'     => array_map(
                static fn(array $t): array => ['key' => $t['slug'], 'name' => $t['name'], 'engine' => $t['engine']],
                Catalog::teams()
            ),
            'countries' => Catalog::countries(),
            'drivers'   => Entry::adminList(Catalog::seasonId()),
        ]);
    }

    /** POST /api/drivers */
    public function apiMutate(): void
    {
        $this->guardApi();

        if (!$this->csrfValid($this->header('X-CSRF-Token'))) {
            $this->json(['error' => 'Your session expired. Reload the page and try again.'], 403);
        }

        $in  = $this->jsonBody();
        $sid = Catalog::seasonId();

        try {
            switch ($in['action'] ?? '') {
                case 'create':
                    $id = Entry::create($sid, (string) ($in['kind'] ?? ''), $in);
                    $this->json(['ok' => true, 'id' => $id, 'drivers' => Entry::adminList($sid)]);

                case 'update':
                    $id = (int) filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
                    if ($id <= 0 || !Entry::update($sid, $id, $in)) {
                        $this->json(['error' => 'That driver no longer exists.'], 404);
                    }
                    $this->json(['ok' => true, 'id' => $id, 'drivers' => Entry::adminList($sid)]);

                case 'delete':
                    $id = (int) filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
                    if ($id <= 0) {
                        $this->json(['error' => 'Invalid request.'], 400);
                    }
                    $result = Entry::delete($sid, $id);
                    if ($result === 'has_results') {
                        $this->json(['error' => 'This driver has championship points recorded and cannot be deleted.'], 409);
                    }
                    if ($result === 'missing') {
                        $this->json(['error' => 'That driver no longer exists.'], 404);
                    }
                    $this->json(['ok' => true, 'drivers' => Entry::adminList($sid)]);

                default:
                    $this->json(['error' => 'Unknown action.'], 400);
            }
        } catch (ValidationException $e) {
            $this->json(['error' => 'Please fix the highlighted fields.', 'errors' => $e->errors], 422);
        }
    }

    /** GET /api/standings */
    public function standingsList(): void
    {
        $this->guardApi();
        $this->json(['csrf' => $this->csrfToken()] + $this->standingsData());
    }

    /** POST /api/standings */
    public function standingsMutate(): void
    {
        $this->guardApi();

        if (!$this->csrfValid($this->header('X-CSRF-Token'))) {
            $this->json(['error' => 'Your session expired. Reload the page and try again.'], 403);
        }

        $in  = $this->jsonBody();
        $sid = Catalog::seasonId();
        $id  = (int) filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
        $gone = ['error' => 'That round no longer exists.'];

        try {
            switch ($in['action'] ?? '') {
                case 'add_round':
                    $newId = Standing::addRound($sid, $in);
                    $this->json(['ok' => true, 'id' => $newId] + $this->standingsData());

                case 'update_round':
                    if ($id <= 0 || !Standing::updateRound($sid, $id, $in)) {
                        $this->json($gone, 404);
                    }
                    $this->json(['ok' => true, 'id' => $id] + $this->standingsData());

                case 'delete_round':
                    if ($id <= 0 || !Standing::deleteRound($sid, $id)) {
                        $this->json($gone, 404);
                    }
                    $this->json(['ok' => true] + $this->standingsData());

                case 'move_round':
                    if ($id <= 0 || !Standing::moveRound($sid, $id, (int) ($in['dir'] ?? 0))) {
                        $this->json($gone, 404);
                    }
                    $this->json(['ok' => true, 'id' => $id] + $this->standingsData());

                case 'save_results':
                    $list = $in['results'] ?? null;
                    if ($id <= 0 || !is_array($list)) {
                        $this->json(['error' => 'Invalid request.'], 400);
                    }
                    if (Standing::saveResults($sid, $id, $list) === null) {
                        $this->json($gone, 404);
                    }
                    $this->json(['ok' => true, 'id' => $id] + $this->standingsData());

                default:
                    $this->json(['error' => 'Unknown action.'], 400);
            }
        } catch (ValidationException $e) {
            $this->json(['error' => 'Please fix the highlighted fields.', 'errors' => $e->errors], 422);
        }
    }

    /** Seluruh data yang dibutuhkan halaman Manage Standings (dipakai GET dan setiap respons POST). */
    private function standingsData(): array
    {
        $sid = Catalog::seasonId();
        return [
            'rounds'  => Standing::adminRounds($sid),
            'tracks'  => Catalog::trackOptions(),
            'drivers' => Standing::adminDrivers($sid),
            'results' => (object) Standing::adminResults($sid),
            'points'  => Catalog::pointsSystem(),
        ];
    }

    private function guardApi(): void
    {
        if ($this->admin() === null) {
            $this->json(['error' => 'Please sign in again.'], 401);
        }
    }
}
