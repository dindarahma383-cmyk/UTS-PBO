<?php
session_start();

// Class buat urusan login/logout, datanya disimpan di session
class AutentikasiPengguna
{
    // Akun yang tersedia (username => password, nama, role)
    private array $akun = [
        'admin'     => ['password' => 'admin123', 'nama' => 'Admin Sekolah', 'role' => 'admin'],
        'petugas'   => ['password' => 'petugas123', 'nama' => 'Petugas Data', 'role' => 'petugas'],
        'mahasiswa' => ['password' => 'mahasiswa123', 'nama' => 'Mahasiswa', 'role' => 'mahasiswa'],
    ];

    // Cek username & password, kalau cocok simpan ke session
    public function login(string $username, string $password): bool
    {
        $akunMasuk = trim($username);
        if (!isset($this->akun[$akunMasuk]) || $this->akun[$akunMasuk]['password'] !== $password) {
            return false; // salah username atau password
        }
        $_SESSION['user'] = [
            'username' => $akunMasuk,
            'nama'     => $this->akun[$akunMasuk]['nama'],
            'role'     => $this->akun[$akunMasuk]['role'],
        ];
        return true;
    }

    // Hapus data user dari session
    public function logout(): void
    {
        unset($_SESSION['user']);
    }

    // Sudah login atau belum
    public function sudahLogin(): bool
    {
        return isset($_SESSION['user']);
    }

    // Data user yang lagi login (null kalau belum)
    public function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    // Role user, default 'guest'
    public function role(): string
    {
        return $_SESSION['user']['role'] ?? 'guest';
    }
}

// Pengaturan hak akses tiap role
class OtorisasiAkses
{
    public const ROLE_ADMIN     = 'admin';
    public const ROLE_PETUGAS   = 'petugas';
    public const ROLE_MAHASISWA = 'mahasiswa';
    public const ROLE_GUEST     = 'guest';

    // Aksi apa saja yang boleh dilakukan tiap role
    private static array $hakAkses = [
        self::ROLE_ADMIN     => ['tambah_siswa', 'ubah_siswa', 'hapus_siswa', 'tambah_nilai', 'reset_data'],
        self::ROLE_PETUGAS   => ['tambah_siswa', 'tambah_nilai'],
        self::ROLE_MAHASISWA => [],
        self::ROLE_GUEST     => [],
    ];

    // true kalau role tersebut boleh melakukan aksi
    public static function boleh(string $role, string $aksi): bool
    {
        return in_array($aksi, self::$hakAkses[$role] ?? [], true);
    }

    // Sama seperti boleh(), tapi melempar exception kalau tidak diizinkan
    public static function cek(string $role, string $aksi): void
    {
        if (!self::boleh($role, $aksi)) {
            throw new RuntimeException("Akses ditolak untuk role '$role' pada aksi '$aksi'.");
        }
    }
}

// Class induk untuk anggota sekolah
class AnggotaSekolah
{
    public const TAHUN_AJARAN = '2026/2027';

    // nama dibuat private, ubahnya lewat setNama()
    private string $nama;
    // yang protected bisa dipakai class turunan
    protected string $nis;
    protected string $kodeJurusan;
    protected string $statusAkun;

    public function __construct(string $nis, string $nama, string $kodeJurusan, string $statusAkun = 'Reguler')
    {
        $this->nis = $nis;
        $this->setNama($nama);
        $this->kodeJurusan = $kodeJurusan;
        $this->statusAkun = $statusAkun;
    }

    // Setter nama, tidak boleh kosong
    public function setNama(string $nama): void
    {
        $teksNama = trim($nama);
        if ($teksNama === '') {
            throw new InvalidArgumentException("Nama tidak boleh kosong.");
        }
        $this->nama = $teksNama;
    }

    // Getter
    public function getNama(): string { return $this->nama; }
    public function getNis(): string { return $this->nis; }
    public function getKodeJurusan(): string { return $this->kodeJurusan; }
    public function getStatusAkun(): string { return $this->statusAkun; }

    // Info singkat dalam satu baris teks
    public function infoSingkat(): string
    {
        return sprintf("[%s] %s (%s) | %s | TA %s", $this->nis, $this->nama, $this->statusAkun, $this->kodeJurusan, self::TAHUN_AJARAN);
    }

    public function __destruct() {}
}

// Turunan AnggotaSekolah khusus untuk siswa
class PesertaDidik extends AnggotaSekolah
{
    // contoh isinya kelas atau asal sekolah
    private string $keterangan;

    public function __construct(string $nis, string $nama, string $kodeJurusan, string $statusAkun, string $keterangan)
    {
        parent::__construct($nis, $nama, $kodeJurusan, $statusAkun);
        $this->keterangan = $keterangan;
    }

    public function getKeterangan(): string { return $this->keterangan; }

    // Override infoSingkat() supaya keterangan ikut tampil
    public function infoSingkat(): string
    {
        return parent::infoSingkat() . " | " . $this->keterangan;
    }
}

// Tempat menyimpan data siswa & nilai sementara (pakai static)
class DataSekolah
{
    // kode jurusan => nama lengkap
    public static array $jurusan = [
        'IPA' => 'ILMU PENGETAHUAN ALAM',
        'IPS' => 'ILMU PENGETAHUAN SOSIAL',
    ];
    public static array $siswa = [];
    public static array $nilai = [];

    // Kosongkan data siswa dan nilai
    public static function resetWadah(): void
    {
        self::$siswa = [];
        self::$nilai = [];
    }

    // Simpan objek PesertaDidik, kode jurusan dicek dulu
    public static function catatSiswa(PesertaDidik $peserta): void
    {
        $kode = $peserta->getKodeJurusan();
        if (!isset(self::$jurusan[$kode])) {
            throw new InvalidArgumentException("Kode jurusan '$kode' tidak terdaftar.");
        }
        self::$siswa[$peserta->getNis()] = [
            'nis'        => $peserta->getNis(),
            'nama'       => $peserta->getNama(),
            'status'     => $peserta->getStatusAkun(),
            'jurusan'    => $kode,
            'keterangan' => $peserta->getKeterangan(),
            'ta'         => PesertaDidik::TAHUN_AJARAN,
        ];
    }

    // Tambah nilai, NIS harus sudah ada di data siswa
    public static function catatNilai(string $nis, string $mapel, int $angka): void
    {
        if (!isset(self::$siswa[$nis])) {
            throw new InvalidArgumentException("NIS '$nis' belum terdaftar.");
        }
        self::$nilai[] = ['nis' => $nis, 'mapel' => $mapel, 'nilai' => $angka];
    }

    // Ambil semua nilai milik satu NIS
    public static function ambilNilaiSiswa(string $nis): array
    {
        return array_values(array_filter(self::$nilai, fn($item) => $item['nis'] === $nis));
    }

    // Kode jurusan -> nama lengkap
    public static function namaJurusan(string $kode): string
    {
        return self::$jurusan[$kode] ?? '-';
    }
}

// Turunan DataSekolah, isinya penentu warna status CRUD
class TampilanWarnaCrud extends DataSekolah
{
    public static function warnaAksi(string $aksi): string
    {
        return match (strtoupper($aksi)) {
            'CREATE' => '#2e7d32', // hijau
            'UPDATE' => '#b26a00', // oranye
            'DELETE' => '#b71c1c', // merah
            'RESET'  => '#006978', // biru kehijauan
            default  => '#5d4037', // cokelat (info awal)
        };
    }
}

$auth = new AutentikasiPengguna();
$role = $auth->role();

// File JSON sebagai "database" + data awalnya
$berkasJson = __DIR__ . '/penyimpanan_siswa.json';
$dataStandar = [
    'siswa' => [
        ['nis' => '202601', 'nama' => 'Alya',  'jurusan' => 'IPA', 'status' => 'Reguler',  'keterangan' => 'Kelas XI MIPA 2 '],
        ['nis' => '202602', 'nama' => 'Bagas', 'jurusan' => 'IPS', 'status' => 'Pindahan', 'keterangan' => 'Asal SMK Negeri 1'],
    ],
    'nilai' => [
        ['nis' => '202601', 'mapel' => 'Matematika', 'nilai' => 88],
        ['nis' => '202601', 'mapel' => 'Bahasa Indonesia', 'nilai' => 85],
    ],
];

// Kalau file belum ada, dibuat dulu dari data awal
if (!file_exists($berkasJson)) {
    file_put_contents($berkasJson, json_encode($dataStandar, JSON_PRETTY_PRINT));
}

$db = json_decode((string)file_get_contents($berkasJson), true);
if (!is_array($db) || !isset($db['siswa'], $db['nilai'])) {
    $db = $dataStandar; // isi file rusak, pakai data awal
}

// Cari index siswa dari NIS-nya, -1 kalau tidak ketemu
$cariIndeksSiswa = function (array $daftar, string $nis): int {
    foreach ($daftar as $i => $baris) {
        if ($baris['nis'] === $nis) {
            return $i;
        }
    }
    return -1;
};

$pesanGagal = '';
$statusAksi = $_GET['status'] ?? 'INFO';
$nisEdit = trim($_GET['edit'] ?? '');
$idxEdit = $nisEdit !== '' ? $cariIndeksSiswa($db['siswa'], $nisEdit) : -1;
// data edit hanya diambil kalau user login dan punya izin ubah
$dataEdit = ($auth->sudahLogin() && $idxEdit >= 0 && OtorisasiAkses::boleh($role, 'ubah_siswa')) ? $db['siswa'][$idxEdit] : null;

// Proses semua form yang dikirim lewat POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    try {
        if ($aksi === 'login') {
            if (!$auth->login($_POST['username'] ?? '', $_POST['password'] ?? '')) {
                throw new InvalidArgumentException("Username atau password salah.");
            }
            header("Location: " . $_SERVER['PHP_SELF'] . "?status=INFO");
            exit;
        }

        if ($aksi === 'logout') {
            $auth->logout();
            header("Location: " . $_SERVER['PHP_SELF'] . "?status=INFO");
            exit;
        }

        // Selain login, semua aksi wajib sudah login dan punya izin
        if (!$auth->sudahLogin()) {
            throw new RuntimeException("Silakan login terlebih dahulu.");
        }
        OtorisasiAkses::cek($role, $aksi);

        if ($aksi === 'tambah_siswa') {
            $statusAksi = 'CREATE';
            $nis = trim($_POST['nis'] ?? '');
            $nama = trim($_POST['nama'] ?? '');
            $jurusan = trim($_POST['jurusan'] ?? 'IPA');
            if ($nis === '' || $nama === '') {
                throw new InvalidArgumentException("NIS dan Nama wajib diisi.");
            }
            if ($cariIndeksSiswa($db['siswa'], $nis) >= 0) {
                throw new InvalidArgumentException("NIS '$nis' sudah dipakai.");
            }
            if (!isset(TampilanWarnaCrud::$jurusan[$jurusan])) {
                throw new InvalidArgumentException("Jurusan tidak valid.");
            }

            $db['siswa'][] = [
                'nis'        => $nis,
                'nama'       => $nama,
                'jurusan'    => $jurusan,
                'status'     => trim($_POST['status'] ?? 'Reguler'),
                'keterangan' => trim($_POST['keterangan'] ?? ''),
            ];
        } elseif ($aksi === 'ubah_siswa') {
            $statusAksi = 'UPDATE';
            $lama = trim($_POST['nis_lama'] ?? '');
            $baru = trim($_POST['nis_baru'] ?? '');
            $jurusan = trim($_POST['jurusan'] ?? 'RPL');
            $pos = $cariIndeksSiswa($db['siswa'], $lama);
            if ($pos < 0 || $baru === '') {
                throw new InvalidArgumentException("Data ubah siswa tidak valid.");
            }
            // NIS baru tidak boleh sama dengan NIS siswa lain
            if ($lama !== $baru && $cariIndeksSiswa($db['siswa'], $baru) >= 0) {
                throw new InvalidArgumentException("NIS '$baru' sudah dipakai.");
            }

            $db['siswa'][$pos] = [
                'nis'        => $baru,
                'nama'       => trim($_POST['nama'] ?? ''),
                'jurusan'    => $jurusan,
                'status'     => trim($_POST['status'] ?? 'Reguler'),
                'keterangan' => trim($_POST['keterangan'] ?? ''),
            ];
            // kalau NIS berubah, NIS di data nilai ikut diganti
            if ($lama !== $baru) {
                foreach ($db['nilai'] as $k => $n) {
                    if ($n['nis'] === $lama) {
                        $db['nilai'][$k]['nis'] = $baru;
                    }
                }
            }
        } elseif ($aksi === 'hapus_siswa') {
            $statusAksi = 'DELETE';
            $nis = trim($_POST['nis'] ?? '');
            // hapus siswa sekaligus nilai-nilainya
            $db['siswa'] = array_values(array_filter($db['siswa'], fn($s) => $s['nis'] !== $nis));
            $db['nilai'] = array_values(array_filter($db['nilai'], fn($n) => $n['nis'] !== $nis));
        } elseif ($aksi === 'tambah_nilai') {
            $statusAksi = 'CREATE';
            $nis = trim($_POST['nis'] ?? '');
            $mapel = trim($_POST['mapel'] ?? '');
            $nilai = (int)($_POST['nilai'] ?? 0);
            if ($mapel === '' || $cariIndeksSiswa($db['siswa'], $nis) < 0) {
                throw new InvalidArgumentException("Pilih siswa valid dan isi nama mapel.");
            }
            $db['nilai'][] = ['nis' => $nis, 'mapel' => $mapel, 'nilai' => $nilai];
        } elseif ($aksi === 'reset_data') {
            $statusAksi = 'RESET';
            $db = $dataStandar;
        }

        // Simpan perubahan, lalu redirect supaya form tidak terkirim ulang saat refresh
        file_put_contents($berkasJson, json_encode($db, JSON_PRETTY_PRINT));
        header("Location: " . $_SERVER['PHP_SELF'] . "?status=" . urlencode($statusAksi));
        exit;
    } catch (Throwable $e) {
        $pesanGagal = $e->getMessage();
    }
}

// Muat ulang data dari JSON ke objek & wadah static
TampilanWarnaCrud::resetWadah();
$koleksiObjek = [];
foreach ($db['siswa'] as $s) {
    $obj = new PesertaDidik($s['nis'], $s['nama'], $s['jurusan'], $s['status'], $s['keterangan']);
    TampilanWarnaCrud::catatSiswa($obj);
    $koleksiObjek[] = $obj;
}
foreach ($db['nilai'] as $n) {
    TampilanWarnaCrud::catatNilai($n['nis'], $n['mapel'], (int)$n['nilai']);
}

$warnaStatus = TampilanWarnaCrud::warnaAksi($statusAksi);
$userAktif = $auth->user();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>UTS  PBO - OOP &amp; CRUD</title>
    <style>
        body { font-family: "Times New Roman", Times, serif; margin: 18px 24px; color: #2b2118; background: #fdfaf5; }
        h1 { font-size: 32px; margin: 0 0 12px 0; color: #3d2817; }
        h2 { font-size: 20px; margin: 18px 0 8px 0; color: #5c3a21; border-bottom: 1px solid #dccbb8; padding-bottom: 3px; display: inline-block; }
        .badge-aksi { font-size: 13px; font-weight: bold; color: <?= htmlspecialchars($warnaStatus) ?>; margin-bottom: 12px; }
        table { border-collapse: collapse; margin-top: 6px; margin-bottom: 18px; background: #fffdf9; }
        th, td { border: 1px solid #9c8268; padding: 5px 10px; text-align: left; }
        th { text-align: center; background: #f4e8d8; color: #3d2817; }
        tr:nth-child(even) td { background: #faf3e8; }
        input, select, button { font-family: inherit; padding: 3px 6px; border: 1px solid #9c8268; background: #fff; color: #2b2118; }
        button { background: #efe0cc; cursor: pointer; }
        button:hover { background: #e3ccb0; }
        a { color: #7a4b1e; }
        .form-row { margin-bottom: 8px; }
        .inline-form { display: inline; }
        .kosong { font-style: italic; color: #7a6a58; }
        .error-box { color: #b71c1c; background: #fdecec; border: 1px solid #e5a9a9; padding: 6px 10px; margin: 8px 0 14px 0; }
        .login-panel { max-width: 340px; margin: 40px auto; border: 1px solid #9c8268; background: #fffdf9; padding: 16px 20px; }
    </style>
</head>
<body>

<?php if ($pesanGagal !== ''): ?>
    <div class="error-box"><?= htmlspecialchars($pesanGagal) ?></div>
<?php endif; ?>

<?php if (!$auth->sudahLogin()): ?>
    <!-- Form login (tampil kalau belum masuk) -->
    <div class="login-panel">
        <h2 style="margin-top:0;">Login</h2>
        <form method="POST" action="">
            <input type="hidden" name="aksi" value="login">
            <div class="form-row"><input type="text" name="username" placeholder="Username" required></div>
            <div class="form-row"><input type="password" name="password" placeholder="Password" required></div>
            <button type="submit">Masuk</button>
        </form>
    </div>
<?php else: ?>

<!-- Info user yang login + tombol logout -->
<h1>UTS  PBO - OOP &amp; CRUD</h1>
<div class="badge-aksi">
    Status Terakhir: <?= htmlspecialchars($statusAksi) ?> | User: <?= htmlspecialchars($userAktif['nama']) ?> (<?= htmlspecialchars($userAktif['role']) ?>)
    <form method="POST" action="" class="inline-form" style="margin-left:10px;">
        <input type="hidden" name="aksi" value="logout">
        <button type="submit">Logout</button>
    </form>
</div>

<?php if ($dataEdit !== null): ?>
    <!-- Form edit siswa -->
    <h2>Edit Siswa (NIS: <?= htmlspecialchars($dataEdit['nis']) ?>)</h2>
    <form method="POST" action="">
        <div class="form-row">
            <input type="hidden" name="aksi" value="ubah_siswa">
            <input type="hidden" name="nis_lama" value="<?= htmlspecialchars($dataEdit['nis']) ?>">
            <input type="text" name="nis_baru" value="<?= htmlspecialchars($dataEdit['nis']) ?>" placeholder="NIS" required>
            <input type="text" name="nama" value="<?= htmlspecialchars($dataEdit['nama']) ?>" placeholder="Nama" required>
            <select name="jurusan">
                <?php foreach (TampilanWarnaCrud::$jurusan as $kode => $namaJur): ?>
                    <option value="<?= htmlspecialchars($kode) ?>" <?= $dataEdit['jurusan'] === $kode ? 'selected' : '' ?>><?= htmlspecialchars($kode) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status">
                <option value="Reguler" <?= $dataEdit['status'] === 'Reguler' ? 'selected' : '' ?>>Reguler</option>
                <option value="Pindahan" <?= $dataEdit['status'] === 'Pindahan' ? 'selected' : '' ?>>Pindahan</option>
            </select>
            <input type="text" name="keterangan" value="<?= htmlspecialchars($dataEdit['keterangan']) ?>" placeholder="Kelas / Asal Sekolah">
            <button type="submit">Update</button>
            <a href="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>">Batal</a>
        </div>
    </form>
<?php elseif (OtorisasiAkses::boleh($role, 'tambah_siswa')): ?>
    <!-- Form tambah siswa (+ tombol reset khusus admin) -->
    <h2>Tambah Siswa</h2>
    <form method="POST" action="">
        <div class="form-row">
            <input type="hidden" name="aksi" value="tambah_siswa">
            <input type="text" name="nis" placeholder="NIS" required>
            <input type="text" name="nama" placeholder="Nama" required>
            <select name="jurusan">
                <?php foreach (TampilanWarnaCrud::$jurusan as $kode => $namaJur): ?>
                    <option value="<?= htmlspecialchars($kode) ?>"><?= htmlspecialchars($kode) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status">
                <option value="Reguler">Reguler</option>
                <option value="Pindahan">Pindahan</option>
            </select>
            <input type="text" name="keterangan" placeholder="Kelas / Asal Sekolah">
            <button type="submit">Simpan</button>
        </div>
    </form>
    <?php if (OtorisasiAkses::boleh($role, 'reset_data')): ?>
        <form method="POST" action="" class="form-row">
            <input type="hidden" name="aksi" value="reset_data">
            <button type="submit">Reset</button>
        </form>
    <?php endif; ?>
<?php endif; ?>

<?php if (OtorisasiAkses::boleh($role, 'tambah_nilai')): ?>
<!-- Form input nilai -->
<h2>Tambah Nilai</h2>
<form method="POST" action="">
    <div class="form-row">
        <input type="hidden" name="aksi" value="tambah_nilai">
        <select name="nis" required>
            <?php foreach (TampilanWarnaCrud::$siswa as $nis => $row): ?>
                <option value="<?= htmlspecialchars($nis) ?>"><?= htmlspecialchars($nis . ' - ' . $row['nama']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="mapel" placeholder="Mapel" required>
        <input type="number" name="nilai" placeholder="Nilai" min="0" max="100" required>
        <button type="submit">Simpan Nilai</button>
    </div>
</form>
<?php endif; ?>

<!-- Tabel data siswa -->
<h2>Data Siswa</h2>
<table>
    <thead>
        <tr>
            <th>NIS</th><th>Nama</th><th>Status</th><th>Jurusan</th><th>Keterangan</th><th>TA</th><th>Aksi</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach (TampilanWarnaCrud::$siswa as $nis => $row): ?>
            <tr>
                <td><?= htmlspecialchars($nis) ?></td>
                <td><?= htmlspecialchars($row['nama']) ?></td>
                <td><?= htmlspecialchars($row['status'] === 'Pindahan' ? 'Siswa Pindahan' : 'Siswa Reguler') ?></td>
                <td><?= htmlspecialchars($row['jurusan'] . ' - ' . TampilanWarnaCrud::namaJurusan($row['jurusan'])) ?></td>
                <td><?= htmlspecialchars($row['keterangan']) ?></td>
                <td><?= htmlspecialchars($row['ta']) ?></td>
                <td>
                    <?php if (OtorisasiAkses::boleh($role, 'ubah_siswa')): ?>
                        <a href="?edit=<?= urlencode($nis) ?>">Edit</a>
                    <?php endif; ?>
                    <?php if (OtorisasiAkses::boleh($role, 'hapus_siswa')): ?>
                        <form method="POST" action="" class="inline-form">
                            <input type="hidden" name="aksi" value="hapus_siswa">
                            <input type="hidden" name="nis" value="<?= htmlspecialchars($nis) ?>">
                            <button type="submit">Hapus</button>
                        </form>
                    <?php endif; ?>
                    <?php if (!OtorisasiAkses::boleh($role, 'ubah_siswa') && !OtorisasiAkses::boleh($role, 'hapus_siswa')): ?>
                        <span class="kosong">-</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<!-- Tabel relasi jurusan - siswa - nilai -->
<h2>Relasi Tabel (jurusan.kode -&gt; siswa.kode_jurusan -&gt; nilai_mapel.nis)</h2>
<table>
    <thead>
        <tr>
            <th>NIS</th><th>Nama</th><th>Jurusan (FK-&gt;PK)</th><th>Nilai</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach (TampilanWarnaCrud::$siswa as $nis => $row): ?>
            <?php
            $daftarNilai = array_map(
                fn($n) => $n['mapel'] . ': ' . $n['nilai'],
                TampilanWarnaCrud::ambilNilaiSiswa($nis)
            );
            ?>
            <tr>
                <td><?= htmlspecialchars($nis) ?></td>
                <td><?= htmlspecialchars($row['nama']) ?></td>
                <td><?= htmlspecialchars($row['jurusan'] . ' - ' . TampilanWarnaCrud::namaJurusan($row['jurusan'])) ?></td>
                <td>
                    <?php if (empty($daftarNilai)): ?>
                        <span class="kosong">belum ada</span>
                    <?php else: ?>
                        <?= htmlspecialchars(implode(', ', $daftarNilai)) ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php endif; ?>

</body>
</html>