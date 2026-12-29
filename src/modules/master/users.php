<?php
// src/modules/master/users.php
require_once __DIR__ . '/../../config/auth.php';
requireRole(['admin']); // Khusus Admin

$pageTitle = 'Manajemen Pengguna';
$pesan = '';
$error = '';
$currentUserId = (int)$_SESSION['user']['id'];

// 1. Proses Tambah Pengguna Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_user') {
    $nama     = trim($_POST['nama'] ?? '');
    $nip      = trim($_POST['nip'] ?? '');
    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'guru';

    $allowedRoles = ['admin', 'pengurus', 'kamad', 'guru'];

    if ($nama === '' || $username === '' || $password === '') {
        $error = 'Nama, Username, dan Password wajib diisi.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif (!in_array($role, $allowedRoles, true)) {
        $error = 'Role tidak valid.';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                INSERT INTO users (nama, nip, username, password_hash, role, aktif)
                VALUES (?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([$nama, $nip ?: null, $username, $hash, $role]);
            $pesan = "Akun '$username' ($role) berhasil dibuat.";
        } catch (PDOException $e) {
            $error = 'Username sudah digunakan. Silakan pilih username lain.';
        }
    }
}

// 2. Proses Reset Password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reset_password') {
    $userId  = (int)($_POST['user_id'] ?? 0);
    $newPass = $_POST['new_password'] ?? '';

    if ($userId > 0 && strlen($newPass) >= 6) {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$hash, $userId]);
        $pesan = 'Password pengguna berhasil direset.';
    } else {
        $error = 'Password baru minimal 6 karakter.';
    }
}

// 3. Proses Aktifkan / Nonaktifkan Akun
if (isset($_GET['toggle'])) {
    $targetId = (int)$_GET['toggle'];
    if ($targetId === $currentUserId) {
        $error = 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
    } else {
        $pdo->prepare("UPDATE users SET aktif = IF(aktif = 1, 0, 1) WHERE id = ?")->execute([$targetId]);
        header('Location: /modules/master/users.php?msg=status_ok');
        exit;
    }
}

// 4. Proses Hapus Akun
if (isset($_GET['hapus'])) {
    $targetId = (int)$_GET['hapus'];
    if ($targetId === $currentUserId) {
        $error = 'Anda tidak dapat menghapus akun Anda sendiri.';
    } else {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
        header('Location: /modules/master/users.php?msg=hapus_ok');
        exit;
    }
}

if (($_GET['msg'] ?? '') === 'status_ok') $pesan = 'Status aktif pengguna berhasil diubah.';
if (($_GET['msg'] ?? '') === 'hapus_ok')  $pesan = 'Akun pengguna berhasil dihapus.';

$daftarUser = $pdo->query("SELECT * FROM users ORDER BY FIELD(role, 'admin', 'kamad', 'pengurus', 'guru'), nama ASC")->fetchAll();

$labelRole = [
    'admin'    => ['Admin / Operator', 'bg-purple-100 text-purple-700'],
    'kamad'    => ['Kepala Madrasah', 'bg-blue-100 text-blue-700'],
    'pengurus' => ['Pengurus Barang', 'bg-emerald-100 text-emerald-700'],
    'guru'     => ['Guru / Pegawai', 'bg-slate-100 text-slate-700'],
];

require_once __DIR__ . '/../../layouts/header.php';
?>

<?php if ($pesan): ?>
    <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm"><?= e($pesan) ?></div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm"><?= e($error) ?></div>
<?php endif; ?>

<!-- Form Tambah Pengguna Baru -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 mb-6">
    <h2 class="font-bold text-slate-800 mb-3 border-b pb-2 text-sm">Tambah Akun Pengguna Baru</h2>
    <form method="POST" class="grid grid-cols-1 md:grid-cols-5 gap-3 text-sm">
        <input type="hidden" name="aksi" value="tambah_user">

        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Nama Lengkap</label>
            <input type="text" name="nama" required placeholder="cth: Siti Aminah, S.Pd." class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">NIP (Opsional)</label>
            <input type="text" name="nip" placeholder="19850101..." class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Username Login</label>
            <input type="text" name="username" required placeholder="cth: pengurus_barang" class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Password Awal</label>
            <input type="password" name="password" required minlength="6" placeholder="Min. 6 karakter" class="w-full px-3 py-2 border rounded-lg">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Hak Akses (Role)</label>
            <select name="role" class="w-full px-3 py-2 border rounded-lg bg-white">
                <option value="pengurus">Pengurus Barang / Sarpras</option>
                <option value="kamad">Kepala Madrasah</option>
                <option value="guru">Guru / Pegawai</option>
                <option value="admin">Admin / Operator</option>
            </select>
        </div>

        <div class="md:col-span-5">
            <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-lg">
                + Buat Akun
            </button>
        </div>
    </form>
</div>

<!-- Tabel Daftar Pengguna -->
<div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-3 border-b bg-slate-50 font-bold text-slate-800 text-sm">Daftar Pengguna Terdaftar</div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 border-b text-xs uppercase">
                <tr>
                    <th class="py-3 px-4">Nama & NIP</th>
                    <th class="py-3 px-4">Username</th>
                    <th class="py-3 px-4">Role</th>
                    <th class="py-3 px-4">Status</th>
                    <th class="py-3 px-4">Reset Password</th>
                    <th class="py-3 px-4 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <?php foreach ($daftarUser as $u): ?>
                <?php
                    [$rText, $rClass] = $labelRole[$u['role']] ?? [$u['role'], 'bg-slate-100 text-slate-700'];
                    $isSelf = ((int)$u['id'] === $currentUserId);
                ?>
                <tr class="hover:bg-slate-50">
                    <td class="py-2.5 px-4">
                        <div class="font-semibold text-slate-800">
                            <?= e($u['nama']) ?>
                            <?= $isSelf ? '<span class="text-[10px] text-emerald-600 font-normal">(Anda)</span>' : '' ?>
                        </div>
                        <div class="text-xs text-slate-400">NIP: <?= e($u['nip'] ?: '-') ?></div>
                    </td>
                    <td class="py-2.5 px-4 font-mono text-xs"><?= e($u['username']) ?></td>
                    <td class="py-2.5 px-4">
                        <span class="px-2 py-0.5 rounded text-xs font-semibold <?= $rClass ?>"><?= e($rText) ?></span>
                    </td>
                    <td class="py-2.5 px-4">
                        <?php if ($u['aktif']): ?>
                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-100 text-emerald-700">Aktif</span>
                        <?php else: ?>
                            <span class="px-2 py-0.5 rounded text-xs font-semibold bg-red-100 text-red-700">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 px-4">
                        <form method="POST" class="flex items-center gap-1" onsubmit="return confirm('Reset password untuk <?= e($u['username']) ?>?')">
                            <input type="hidden" name="aksi" value="reset_password">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="password" name="new_password" required minlength="6" placeholder="Pass baru..."
                                   class="px-2 py-1 border rounded text-xs w-28">
                            <button type="submit" class="px-2.5 py-1 bg-amber-500 hover:bg-amber-600 text-white text-xs rounded font-medium">
                                Reset
                            </button>
                        </form>
                    </td>
                    <td class="py-2.5 px-4 text-right space-x-2 text-xs whitespace-nowrap">
                        <?php if (!$isSelf): ?>
                            <a href="?toggle=<?= $u['id'] ?>" class="text-blue-600 hover:underline">
                                <?= $u['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                            </a>
                            <a href="?hapus=<?= $u['id'] ?>" onclick="return confirm('Hapus akun <?= e($u['username']) ?> secara permanen?')"
                               class="text-red-600 hover:underline">Hapus</a>
                        <?php else: ?>
                            <span class="text-slate-400">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../layouts/footer.php'; ?>
