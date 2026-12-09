
<?php
require_once "../config/koneksi.php";
require_once "../config/auth_check.php";

cekRole('admin');

$pesan = $_SESSION['pesan_barang'] ?? '';
unset($_SESSION['pesan_barang']);

// ==========================================
// PROSES TAMBAH BARANG
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama_barang'] ?? '');
    $kodeScan = trim($_POST['kode_barang'] ?? '');
    $kategori = (int)($_POST['kategori_id'] ?? 0);
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $stok = filter_var($_POST['stok'] ?? null, FILTER_VALIDATE_INT);
    $kondisi = $_POST['kondisi'] ?? 'baik';
    $lokasi = trim($_POST['lokasi'] ?? '');

    // Validasi
    if (
        $nama === '' ||
        $stok === false ||
        $stok < 0 ||
        !in_array($kondisi, ['baik', 'rusak', 'perawatan'], true)
    ) {
        $_SESSION['pesan_barang'] = "Data barang tidak valid!";
        header("Location: barang.php");
        exit;
    }

    // Validasi panjang kode
    if (strlen($kodeScan) > 100) {
        $_SESSION['pesan_barang'] = "Kode barcode terlalu panjang!";
        header("Location: barang.php");
        exit;
    }

    // ======================================
    // GENERATE KODE BARANG OTOMATIS
    // ======================================
    if ($kodeScan === '') {

        $kode = 'BRG-' . date('Ymd') . '-' .
            strtoupper(bin2hex(random_bytes(3)));

    } else {

        $kode = $kodeScan;

    }

    // ======================================
    // CEK BARCODE DUPLIKAT
    // ======================================
    $cekKode = mysqli_prepare(
        $conn,
        "SELECT id FROM barang WHERE kode_barang = ? LIMIT 1"
    );

    mysqli_stmt_bind_param($cekKode, "s", $kode);
    mysqli_stmt_execute($cekKode);

    $hasilKode = mysqli_stmt_get_result($cekKode);

    if (mysqli_num_rows($hasilKode) > 0) {

        mysqli_stmt_close($cekKode);

        $_SESSION['pesan_barang'] =
            "Barcode sudah digunakan oleh barang lain!";

        header("Location: barang.php");
        exit;
    }

    mysqli_stmt_close($cekKode);

    // ======================================
    // SIMPAN BARANG
    // ======================================
    $query = "
        INSERT INTO barang
        (
            kode_barang,
            nama_barang,
            kategori_id,
            deskripsi,
            stok,
            kondisi,
            lokasi
        )
        VALUES (?, ?, NULLIF(?, 0), ?, ?, ?, ?)
    ";

    $stmt = mysqli_prepare($conn, $query);

    if (!$stmt) {
        die("Query gagal: " . htmlspecialchars(mysqli_error($conn)));
    }

    mysqli_stmt_bind_param(
        $stmt,
        "ssisiss",
        $kode,
        $nama,
        $kategori,
        $deskripsi,
        $stok,
        $kondisi,
        $lokasi
    );

    if (mysqli_stmt_execute($stmt)) {

        $idBarang = mysqli_insert_id($conn);

        // KODE ASET OTOMATIS
        $kodeAset = 'ASET-' .
            str_pad((string)$idBarang, 6, '0', STR_PAD_LEFT);

        $update = mysqli_prepare(
            $conn,
            "UPDATE barang SET kode_aset = ? WHERE id = ?"
        );

        if ($update) {

            mysqli_stmt_bind_param(
                $update,
                "si",
                $kodeAset,
                $idBarang
            );

            mysqli_stmt_execute($update);
            mysqli_stmt_close($update);

            $_SESSION['pesan_barang'] =
                "Barang berhasil ditambahkan! Kode Barang: " .
                $kode . " | Kode Aset: " . $kodeAset;

        } else {

            $_SESSION['pesan_barang'] =
                "Barang tersimpan, tetapi kode aset gagal dibuat.";

        }

    } else {

        $_SESSION['pesan_barang'] =
            "Gagal menambahkan barang: " .
            mysqli_stmt_error($stmt);

    }

    mysqli_stmt_close($stmt);

    header("Location: barang.php");
    exit;
}

// ==========================================
// DATA KATEGORI
// ==========================================
$kategoriData = mysqli_query(
    $conn,
    "SELECT * FROM kategori ORDER BY nama_kategori ASC"
);

if (!$kategoriData) {
    die("Gagal mengambil kategori: " . htmlspecialchars(mysqli_error($conn)));
}

// ==========================================
// DATA BARANG
// ==========================================
$dataBarang = mysqli_query($conn, "
    SELECT b.*, k.nama_kategori
    FROM barang b
    LEFT JOIN kategori k ON b.kategori_id = k.id
    ORDER BY b.id DESC
");

if (!$dataBarang) {
    die(
        "Gagal mengambil data barang. Pastikan kolom kode_aset sudah dibuat. " .
        htmlspecialchars(mysqli_error($conn))
    );
}
?>

<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Data Barang - LabLoan</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<!-- JSBARCODE -->
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

<!-- QRCODE -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<!-- BARCODE SCANNER -->
<script src="https://unpkg.com/html5-qrcode"></script>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Poppins, Arial, sans-serif;
}

body {
    background: #f3f6fb;
    color: #26374b;
    padding: 25px;
}

.container {
    max-width: 1200px;
    margin: auto;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.header h2 {
    font-size: 24px;
}

.header p {
    color: #8995a5;
    font-size: 13px;
    margin-top: 5px;
}

.btn {
    display: inline-block;
    border: none;
    padding: 11px 16px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: .3s;
}

.btn:hover {
    transform: translateY(-2px);
}

.btn-blue {
    background: #17649a;
    color: white;
}

.btn-green {
    background: #16845a;
    color: white;
}

.btn-gray {
    background: #e8edf3;
    color: #34465c;
}

.form-card,
.section-card {
    background: white;
    border-radius: 13px;
    padding: 24px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,.03);
}

.form-card h3,
.section-card h3 {
    margin-bottom: 20px;
    font-size: 17px;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    font-size: 13px;
    background: white;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #17649a;
}

.full {
    grid-column: 1 / -1;
}

.alert {
    padding: 14px;
    background: #e4f7ec;
    color: #16845a;
    border-radius: 9px;
    font-size: 13px;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

/* BARCODE INPUT */

.barcode-input {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.barcode-input input {
    flex: 1;
    min-width: 200px;
}

.scan-help {
    color: #8995a5;
    font-size: 11px;
    margin-top: 8px;
}

/* SCANNER */

.scanner-box {
    display: none;
    margin-top: 18px;
    padding: 15px;
    background: #f5f8fc;
    border: 1px solid #dce3ec;
    border-radius: 12px;
    max-width: 500px;
    animation: muncul .3s ease;
}

.scanner-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.scanner-header h4 {
    font-size: 13px;
}

#reader {
    width: 100%;
    overflow: hidden;
    border-radius: 10px;
}

.scan-status {
    font-size: 11px;
    color: #8995a5;
    margin-top: 10px;
}

.scan-success {
    color: #16845a;
    font-weight: 600;
}

.scan-error {
    color: #c03939;
}

.label-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
}

/* LABEL INVENTARIS */

.asset-label {
    position: relative;
    width: 100%;
    aspect-ratio: 1.98 / 1;
    min-height: 150px;
    background: #fff;
    border: 1px solid #b9c2cf;
    border-radius: 11px;
    padding: 12px;
    overflow: hidden;
    break-inside: avoid;
}

.asset-name {
    font-size: 15px;
    line-height: 1.25;
    font-weight: 700;
    margin-bottom: 7px;
    padding-right: 88px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.asset-info {
    font-size: 10px;
    line-height: 1.55;
    padding-right: 88px;
    overflow-wrap: anywhere;
}

.asset-info strong {
    font-size: 10px;
}

.qr-area {
    position: absolute;
    width: 68px;
    height: 68px;
    top: 35px;
    right: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.qr-area img,
.qr-area canvas {
    width: 68px !important;
    height: 68px !important;
}

.barcode-area {
    position: absolute;
    left: 12px;
    bottom: 9px;
    width: 58%;
    text-align: center;
}

.barcode-area svg {
    width: 100%;
    height: 38px;
}

.barcode-text {
    font-size: 7px;
    margin-top: -2px;
}

.label-actions {
    position: absolute;
    right: 10px;
    bottom: 9px;
}

.empty {
    padding: 40px;
    text-align: center;
    background: white;
    border-radius: 10px;
    grid-column: 1 / -1;
    color: #7c8999;
}

@keyframes muncul {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media(max-width:700px) {

    body {
        padding: 12px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .label-list {
        grid-template-columns: 1fr;
    }

    .header h2 {
        font-size: 19px;
    }
}

/* CETAK LABEL A4 */

@media print {

    @page {
        size: A4;
        margin: 10mm;
    }

    body {
        background: white !important;
        padding: 0 !important;
        margin: 0 !important;
        color: #111 !important;
    }

    .no-print,
    .header,
    .alert,
    .form-card,
    .section-card > h3,
    .label-actions {
        display: none !important;
    }

    .container {
        max-width: none;
        margin: 0;
    }

    .section-card {
        display: block !important;
        box-shadow: none !important;
        border: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .label-list {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 5mm !important;
    }

    .asset-label {
        width: 100% !important;
        min-height: 0 !important;
        aspect-ratio: 1.98 / 1;
        border: 1px solid #999 !important;
        border-radius: 7px !important;
        padding: 10px !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .asset-name {
        font-size: 12px !important;
    }

    .asset-info,
    .asset-info strong {
        font-size: 9px !important;
    }

    .qr-area {
        width: 60px !important;
        height: 60px !important;
        top: 30px !important;
        right: 10px !important;
    }

    .qr-area img,
    .qr-area canvas {
        width: 60px !important;
        height: 60px !important;
    }

    .barcode-area {
        left: 10px !important;
        bottom: 7px !important;
        width: 58% !important;
    }

    .barcode-area svg {
        height: 32px !important;
    }

    .barcode-text {
        font-size: 6px !important;
    }

    .asset-label {
        break-inside: avoid;
        page-break-inside: avoid;
    }
}

/* CETAK SATU LABEL */

@media print {

    body.print-one .asset-label:not(.selected) {
        display: none !important;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header no-print">

        <div>
            <h2>📦 Data Barang Laboratorium</h2>
            <p>Tambah dan kelola inventaris alat laboratorium.</p>
        </div>

        <div>
            <a href="dashboard.php" class="btn btn-gray">
                ← Dashboard
            </a>

            <button
                type="button"
                onclick="cetakSemua()"
                class="btn btn-green"
            >
                🖨 Cetak Semua Label
            </button>
        </div>

    </div>

    <!-- PESAN -->

    <?php if ($pesan): ?>

        <div class="alert no-print">
            <?= htmlspecialchars($pesan) ?>
        </div>

    <?php endif; ?>


    <!-- FORM TAMBAH BARANG -->

    <div class="form-card no-print">

        <h3>➕ Tambah Barang Baru</h3>

        <form method="POST" id="formBarang">

            <div class="form-grid">

                <!-- SCAN BARCODE -->

                <div class="form-group full">

                    <label>🏷️ Kode Barang / Scan Barcode</label>

                    <div class="barcode-input">

                        <input
                            type="text"
                            name="kode_barang"
                            id="kode_barang"
                            placeholder="Scan barcode atau isi manual"
                            autocomplete="off"
                        >

                        <button
                            type="button"
                            class="btn btn-green"
                            onclick="mulaiScan()"
                        >
                            📷 Scan Barcode
                        </button>

                    </div>

                    <p class="scan-help">
                        Scan barcode menggunakan kamera atau masukkan
                        kode secara manual. Kosongkan untuk kode otomatis.
                    </p>

                    <!-- AREA KAMERA -->

                    <div class="scanner-box" id="scanner-container">

                        <div class="scanner-header">

                            <h4>📷 Scanner Barcode</h4>

                            <button
                                type="button"
                                class="btn btn-gray"
                                onclick="hentikanScan()"
                            >
                                ✖ Tutup
                            </button>

                        </div>

                        <div id="reader"></div>

                        <p class="scan-status" id="scan-status">
                            Arahkan barcode ke kamera.
                        </p>

                    </div>

                </div>


                <!-- NAMA BARANG -->

                <div class="form-group">

                    <label>Nama Barang</label>

                    <input
                        type="text"
                        name="nama_barang"
                        placeholder="Contoh: Laptop ASUS"
                        required
                    >

                </div>


                <!-- KATEGORI -->

                <div class="form-group">

                    <label>Kategori Barang</label>

                    <select name="kategori_id">

                        <option value="0">
                            -- Tanpa Kategori --
                        </option>

                        <?php while ($kat = mysqli_fetch_assoc($kategoriData)): ?>

                            <option value="<?= (int)$kat['id'] ?>">
                                <?= htmlspecialchars($kat['nama_kategori']) ?>
                            </option>

                        <?php endwhile; ?>

                    </select>

                </div>


                <!-- STOK -->

                <div class="form-group">

                    <label>Jumlah Stok</label>

                    <input
                        type="number"
                        name="stok"
                        min="0"
                        placeholder="Contoh: 10"
                        required
                    >

                </div>


                <!-- KONDISI -->

                <div class="form-group">

                    <label>Kondisi Barang</label>

                    <select name="kondisi" required>

                        <option value="baik">Baik</option>
                        <option value="rusak">Rusak</option>
                        <option value="perawatan">Perawatan</option>

                    </select>

                </div>


                <!-- LOKASI -->

                <div class="form-group">

                    <label>Lokasi Barang</label>

                    <input
                        type="text"
                        name="lokasi"
                        placeholder="Contoh: Lab Komputer"
                    >

                </div>


                <!-- DESKRIPSI -->

                <div class="form-group">

                    <label>Deskripsi</label>

                    <input
                        type="text"
                        name="deskripsi"
                        placeholder="Keterangan barang"
                    >

                </div>


                <!-- SUBMIT -->

                <div class="full">

                    <button
                        type="submit"
                        class="btn btn-blue"
                        id="btnSimpan"
                    >
                        + Simpan Barang
                    </button>

                </div>

            </div>

        </form>

    </div>


    <!-- LABEL INVENTARIS -->

    <div class="section-card">

        <h3 class="no-print">
            🏷️ Label Inventaris Barang
        </h3>

        <div class="label-list">

        <?php

        $nomor = 0;

        while ($row = mysqli_fetch_assoc($dataBarang)):

            $nomor++;

            $kodeAset = $row['kode_aset'] ??
                ('ASET-' . str_pad(
                    (string)$row['id'],
                    6,
                    '0',
                    STR_PAD_LEFT
                ));

            if (!$kodeAset) {
                $kodeAset = 'ASET-' . str_pad(
                    (string)$row['id'],
                    6,
                    '0',
                    STR_PAD_LEFT
                );
            }

            $kodeBarang = $row['kode_barang'];
            $namaBarang = $row['nama_barang'];

            $lokasiBarang = $row['lokasi'] ?: 'Belum ditentukan';

            $qrData = json_encode([
                'kode_aset' => $kodeAset,
                'kode_barang' => $kodeBarang
            ], JSON_UNESCAPED_UNICODE);

        ?>

            <div
                class="asset-label"
                data-id="<?= $nomor ?>"
            >

                <div class="asset-name">

                    <?= htmlspecialchars($namaBarang) ?>
                    — <?= htmlspecialchars($kodeBarang) ?>

                </div>


                <div class="asset-info">

                    <strong>Kode Aset:</strong><br>

                    <?= htmlspecialchars($kodeAset) ?><br>

                    <strong>Kode Barang:</strong>

                    <?= htmlspecialchars($kodeBarang) ?><br>

                    <strong>Lokasi:</strong>

                    <?= htmlspecialchars($lokasiBarang) ?>

                </div>


                <!-- QR CODE -->

                <div
                    class="qr-area"
                    data-qr="<?= htmlspecialchars(
                        $qrData,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                ></div>


                <!-- BARCODE BATANG -->

                <div class="barcode-area">

                    <svg
                        class="barcode"
                        data-code="<?= htmlspecialchars(
                            $kodeBarang,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    ></svg>

                    <div class="barcode-text">
                        <?= htmlspecialchars($kodeBarang) ?>
                    </div>

                </div>


                <!-- TOMBOL CETAK -->

                <div class="label-actions no-print">

                    <button
                        type="button"
                        class="btn btn-blue"
                        onclick="cetakSatu(<?= $nomor ?>)"
                    >
                        Cetak Label
                    </button>

                </div>

            </div>

        <?php endwhile; ?>


        <?php if ($nomor === 0): ?>

            <div class="empty">

                Belum ada barang.

                Silakan tambahkan barang terlebih dahulu.

            </div>

        <?php endif; ?>

        </div>

    </div>

</div>


<script>

// ==========================================
// GENERATE BARCODE DAN QR CODE
// ==========================================

document.addEventListener("DOMContentLoaded", function () {

    // BARCODE BATANG

    document.querySelectorAll(".barcode").forEach(function (svg) {

        try {

            JsBarcode(svg, svg.dataset.code, {

                format: "CODE128",
                width: 1.5,
                height: 35,
                displayValue: false,
                margin: 2,
                lineColor: "#000000"

            });

        } catch (error) {

            console.error("Barcode gagal dibuat:", error);

        }

    });


    // QR CODE

    document.querySelectorAll(".qr-area").forEach(function (area) {

        try {

            new QRCode(area, {

                text: area.dataset.qr,
                width: 68,
                height: 68,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.M

            });

        } catch (error) {

            console.error("QR Code gagal dibuat:", error);

        }

    });

});


// ==========================================
// BARCODE SCANNER
// ==========================================

let barcodeScanner = null;
let scannerAktif = false;
let sedangScan = false;


// MULAI SCAN

async function mulaiScan() {

    if (scannerAktif || sedangScan) return;

    if (typeof Html5Qrcode === "undefined") {

        alert("Library scanner gagal dimuat. Periksa koneksi internet.");

        return;

    }

    document.getElementById("scanner-container").style.display = "block";

    document.getElementById("scan-status").innerText =
        "Menyiapkan kamera...";

    barcodeScanner = new Html5Qrcode("reader", {

        formatsToSupport: [

            Html5QrcodeSupportedFormats.CODE_128,
            Html5QrcodeSupportedFormats.CODE_39,
            Html5QrcodeSupportedFormats.CODE_93,
            Html5QrcodeSupportedFormats.EAN_13,
            Html5QrcodeSupportedFormats.EAN_8,
            Html5QrcodeSupportedFormats.UPC_A,
            Html5QrcodeSupportedFormats.UPC_E,
            Html5QrcodeSupportedFormats.ITF,
            Html5QrcodeSupportedFormats.QR_CODE

        ],

        verbose: false

    });

    try {

        await barcodeScanner.start(

            { facingMode: "environment" },

            {

                fps: 10,

                qrbox: function (width, height) {

                    return {

                        width: Math.min(300, width * 0.85),
                        height: Math.min(150, height * 0.5)

                    };

                },

                aspectRatio: 1.5

            },

            async function (decodedText) {

                if (sedangScan) return;

                sedangScan = true;

                document.getElementById("kode_barang").value =
                    decodedText.trim();

                document.getElementById("scan-status").innerText =
                    "✓ Barcode berhasil dipindai!";

                document.getElementById("scan-status").className =
                    "scan-status scan-success";

                // Hentikan kamera setelah berhasil scan

                await hentikanScan();

                alert(
                    "Barcode berhasil dipindai: " + decodedText
                );

                sedangScan = false;

                document.getElementById("nama_barang").focus();

            },

            function (errorMessage) {

                // Tidak perlu menampilkan error setiap frame.

            }

        );

        scannerAktif = true;

        document.getElementById("scan-status").innerText =
            "Arahkan barcode ke kamera.";

    } catch (error) {

        console.error(error);

        document.getElementById("scan-status").innerText =
            "Kamera gagal dibuka. Periksa izin kamera browser.";

        document.getElementById("scan-status").className =
            "scan-status scan-error";

        if (barcodeScanner) {

            try {
                await barcodeScanner.clear();
            } catch (e) {}

        }

        barcodeScanner = null;

        scannerAktif = false;

    }

}


// HENTIKAN SCANNER

async function hentikanScan() {

    if (barcodeScanner) {

        try {

            if (scannerAktif) {

                await barcodeScanner.stop();

            }

            await barcodeScanner.clear();

        } catch (error) {

            console.error(error);

        }

    }

    scannerAktif = false;
    barcodeScanner = null;

    document.getElementById("scanner-container").style.display = "none";

}


// ==========================================
// CETAK SEMUA LABEL
// ==========================================

function cetakSemua() {

    document.body.classList.remove("print-one");

    window.print();

}


// ==========================================
// CETAK SATU LABEL
// ==========================================

function cetakSatu(id) {

    document.querySelectorAll(".asset-label").forEach(function (label) {

        label.classList.remove("selected");

    });

    const label = document.querySelector(
        '.asset-label[data-id="' + id + '"]'
    );

    if (!label) return;

    label.classList.add("selected");

    document.body.classList.add("print-one");

    window.print();

}


// RESET SETELAH CETAK

window.addEventListener("afterprint", function () {

    document.body.classList.remove("print-one");

    document.querySelectorAll(".asset-label").forEach(function (label) {

        label.classList.remove("selected");

    });

});

</script>

</body>
</html>
