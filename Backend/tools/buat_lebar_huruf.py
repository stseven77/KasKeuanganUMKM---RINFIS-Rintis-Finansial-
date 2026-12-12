#!/usr/bin/env python3
"""Hasilkan app/Services/Laporan/FontHelvetica.php: lebar huruf Helvetica dan Helvetica-Bold (per 1000 unit) untuk
kode WinAnsi (CP1252) 0..255, diambil dari metrik font standar PDF milik reportlab. Dipakai PdfLaporan untuk mengukur teks
(rata kanan, pemotongan, pembungkusan baris) tanpa pustaka PDF eksternal.

Jalankan ulang hanya bila ingin membuat ulang berkas itu:  python3 tools/buat_lebar_huruf.py
"""
import os
from reportlab.pdfbase import pdfmetrics

KOKO = os.path.join(os.path.dirname(__file__), '..', 'app', 'Services', 'Laporan', 'FontHelvetica.php')


def lebar(font):
    hasil = []
    for kode in range(256):
        if kode < 32:
            hasil.append(0)
            continue
        try:
            ch = bytes([kode]).decode('cp1252')
        except UnicodeDecodeError:
            hasil.append(0)  # kode kosong di CP1252 (0x81, 0x8D, 0x8F, 0x90, 0x9D)
            continue
        hasil.append(int(round(pdfmetrics.stringWidth(ch, font, 1000))))
    return hasil


def larik(nama, nilai):
    baris = []
    for i in range(0, 256, 16):
        baris.append('        ' + ', '.join(str(v) for v in nilai[i:i + 16]) + ',')
    baris[-1] = baris[-1].rstrip(',')
    return '    public const %s = [\n%s\n    ];\n' % (nama, '\n'.join(baris))


isi = """<?php

namespace App\\Services\\Laporan;

/**
 * Lebar huruf (per 1000 unit font) untuk font standar PDF Helvetica dan Helvetica-Bold, indeks = kode WinAnsi / CP1252 (0..255).
 * DIHASILKAN oleh tools/buat_lebar_huruf.py dari metrik reportlab; jangan disunting tangan.
 */
final class FontHelvetica
{
%s
%s}
""" % (larik('BIASA', lebar('Helvetica')), larik('TEBAL', lebar('Helvetica-Bold')))

with open(KOKO, 'w', encoding='utf-8') as f:
    f.write(isi)
print('ditulis', os.path.normpath(KOKO))
