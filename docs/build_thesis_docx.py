#!/usr/bin/env python3
"""
Build complete Master's Thesis (.docx) for Lintang Amarul Fatah (NIM 25.01.85.0020)
extending `docs/BAB_1-3_Lintang_Amarul_Fatah_revisi.docx` strictly according to
`docs/panduan tesis v4.pdf` (FTII Universitas Stikubank Semarang).

Preserves 100% of existing BAB I–III styles, tables, figures, equations, margins,
and Daftar Pustaka while adding:
- Bagian Awal (Placeholder Persetujuan/Pengesahan/Keaslian, Kata Pengantar, Daftar Lampiran,
  Abstrak Indonesia, Abstract English, updated Daftar Isi / Tabel / Gambar entries)
- BAB IV HASIL DAN PEMBAHASAN (RM1–RM6, tables, high-DPI ML/SHAP plots, web UI figures,
  Black-Box tests, highlighted dummy placeholders for field/rater surveys)
- BAB V KESIMPULAN DAN SARAN (5.1 Kesimpulan, 5.2 Saran)
- LAMPIRAN (Lampiran 1–4)
"""

from __future__ import annotations

import pathlib
import re
from typing import Iterable

import docx
from docx.enum.table import WD_ALIGN_VERTICAL, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_COLOR_INDEX
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import nsdecls, qn
from docx.shared import Cm, Inches, Pt, RGBColor

ROOT = pathlib.Path("/Users/clttoolboxmacm1/Documents/Project/tesis-lintang")
SRC_DOCX = ROOT / "docs/BAB_1-3_Lintang_Amarul_Fatah_revisi.docx"
OUT_DOCX = ROOT / "docs/TESIS_LENGKAP_BAB_1-5_Lintang_Amarul_Fatah.docx"
SCREENSHOT_DIR = ROOT / "docs/screenshots"


def set_cell_shading(cell, fill_hex: str) -> None:
    tcPr = cell._tc.get_or_add_tcPr()
    shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="{fill_hex}"/>')
    tcPr.append(shd)


def set_cell_margins(cell, top=60, bottom=60, left=100, right=100) -> None:
    tcPr = cell._tc.get_or_add_tcPr()
    tcMar = OxmlElement("w:tcMar")
    for side, val in (("top", top), ("bottom", bottom), ("left", left), ("right", right)):
        node = OxmlElement(f"w:{side}")
        node.set(qn("w:w"), str(val))
        node.set(qn("w:type"), "dxa")
        tcMar.append(node)
    tcPr.append(tcMar)


def set_table_borders(table, border_color: str = "444444") -> None:
    tblPr = table._tbl.tblPr
    borders = parse_xml(
        f'<w:tblBorders {nsdecls("w")}>'
        f'  <w:top w:val="single" w:sz="6" w:space="0" w:color="{border_color}"/>'
        f'  <w:bottom w:val="single" w:sz="6" w:space="0" w:color="{border_color}"/>'
        f'  <w:insideH w:val="single" w:sz="4" w:space="0" w:color="CCCCCC"/>'
        f'  <w:left w:val="none"/>'
        f'  <w:right w:val="none"/>'
        f'  <w:insideV w:val="none"/>'
        f"</w:tblBorders>"
    )
    tblPr.append(borders)


def add_rich_runs(paragraph, text: str, font_name="Times New Roman", font_size=None,
                  highlight_yellow: bool = False, bold_default: bool = False,
                  italic_default: bool = False) -> None:
    """
    Recursively parse inline **bold**, *italic*, and `code` markup into proper Word runs
    without leaking raw Markdown markers (**, *, `) into the .docx output.
    """
    pattern = re.compile(r"(\*\*(?:(?!\*\*).)+\*\*|`[^`\n]+`|\*[^*\n]+?\*)")
    pos = 0
    for match in pattern.finditer(text):
        if match.start() > pos:
            plain = text[pos:match.start()]
            run = paragraph.add_run(plain)
            run.bold = bold_default
            run.italic = italic_default
            run.font.name = font_name
            if font_size is not None:
                run.font.size = Pt(font_size)
            if highlight_yellow:
                run.font.highlight_color = WD_COLOR_INDEX.YELLOW

        tok = match.group(0)
        if tok.startswith("**") and tok.endswith("**"):
            inner = tok[2:-2]
            add_rich_runs(
                paragraph, inner, font_name=font_name, font_size=font_size,
                highlight_yellow=highlight_yellow, bold_default=True,
                italic_default=italic_default,
            )
        elif tok.startswith("`") and tok.endswith("`"):
            inner = tok[1:-1]
            run = paragraph.add_run(inner)
            run.bold = bold_default
            run.italic = italic_default
            run.font.name = font_name
            if font_size is not None:
                run.font.size = Pt(font_size)
            if highlight_yellow:
                run.font.highlight_color = WD_COLOR_INDEX.YELLOW
        elif tok.startswith("*") and tok.endswith("*"):
            inner = tok[1:-1]
            add_rich_runs(
                paragraph, inner, font_name=font_name, font_size=font_size,
                highlight_yellow=highlight_yellow, bold_default=bold_default,
                italic_default=True,
            )
        pos = match.end()

    if pos < len(text):
        tail = text[pos:]
        run = paragraph.add_run(tail)
        run.bold = bold_default
        run.italic = italic_default
        run.font.name = font_name
        if font_size is not None:
            run.font.size = Pt(font_size)
        if highlight_yellow:
            run.font.highlight_color = WD_COLOR_INDEX.YELLOW


class DocInserter:
    """Helper to insert formatted paragraphs, tables, and figures cleanly before an anchor paragraph or at doc end."""

    def __init__(self, doc: docx.Document, anchor_para=None):
        self.doc = doc
        self.anchor = anchor_para  # None means append to end of document

    def _new_para(self, style_name: str | None = None):
        if self.anchor is not None:
            p = self.anchor.insert_paragraph_before("")
            if style_name:
                p.style = self.doc.styles[style_name]
            return p
        p = self.doc.add_paragraph("")
        if style_name:
            p.style = self.doc.styles[style_name]
        return p

    def page_break(self) -> None:
        p = self._new_para("Normal")
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        p.add_run().add_break(docx.enum.text.WD_BREAK.PAGE)

    def heading1(self, text: str, page_break_before: bool = True) -> None:
        if page_break_before:
            self.page_break()
        p = self._new_para("Heading 1")
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        run = p.add_run(text)
        run.font.name = "Times New Roman"
        run.font.size = Pt(12)
        run.bold = True

    def heading2(self, text: str) -> None:
        p = self._new_para("Heading 2")
        run = p.add_run(text)
        run.font.name = "Times New Roman"
        run.font.size = Pt(12)
        run.bold = True

    def heading3(self, text: str) -> None:
        p = self._new_para("Heading 3")
        run = p.add_run(text)
        run.font.name = "Times New Roman"
        run.font.size = Pt(12)
        run.bold = True

    def body(self, text: str, no_indent: bool = False, single_space: bool = False,
             italic_all: bool = False, highlight_yellow: bool = False) -> None:
        style = "Spasi Satu" if single_space else ("Isi Naskah Tanpa Indent" if no_indent else "Isi Naskah")
        p = self._new_para(style)
        p.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        add_rich_runs(p, text, font_size=12, highlight_yellow=highlight_yellow, italic_default=italic_all)

    def bullet(self, text: str, highlight_yellow: bool = False) -> None:
        p = self._new_para("Daftar Naskah")
        p.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        add_rich_runs(p, text, font_size=12, highlight_yellow=highlight_yellow)

    def dummy_note_box(self, title: str, body_text: str) -> None:
        """Insert a clearly highlighted yellow warning/placeholder box for user replacement."""
        tbl = self.doc.add_table(rows=1, cols=1)
        tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
        cell = tbl.cell(0, 0)
        set_cell_shading(cell, "FFF3B0")
        set_cell_margins(cell, top=100, bottom=100, left=140, right=140)
        tcPr = cell._tc.get_or_add_tcPr()
        tcPr.append(
            parse_xml(
                f'<w:tcBorders {nsdecls("w")}>'
                f'  <w:top w:val="single" w:sz="8" w:space="0" w:color="D97706"/>'
                f'  <w:bottom w:val="single" w:sz="8" w:space="0" w:color="D97706"/>'
                f'  <w:left w:val="single" w:sz="18" w:space="0" w:color="D97706"/>'
                f'  <w:right w:val="single" w:sz="8" w:space="0" w:color="D97706"/>'
                f"</w:tcBorders>"
            )
        )
        p = cell.paragraphs[0]
        p.style = self.doc.styles["Teks Tabel"]
        p.alignment = WD_ALIGN_PARAGRAPH.LEFT
        p.paragraph_format.space_before = Pt(0)
        p.paragraph_format.space_after = Pt(0)
        r1 = p.add_run(f"[CATATAN PENULIS / DATA DUMMY — {title}]\n")
        r1.bold = True
        r1.font.name = "Times New Roman"
        r1.font.size = Pt(10)
        r1.font.color.rgb = RGBColor(0x92, 0x40, 0x0E)
        add_rich_runs(p, body_text, font_size=10)

        if self.anchor is not None:
            self.anchor._p.addprevious(tbl._tbl)
        sp = self._new_para("Spasi Satu")
        sp.paragraph_format.space_before = Pt(0)
        sp.paragraph_format.space_after = Pt(0)

    def add_table(self, caption: str, headers: list[str], rows: list[list[str]],
                  col_widths_cm: list[float] | None = None,
                  right_align_cols: set[int] | None = None,
                  highlight_rows: set[int] | None = None,
                  is_dummy_table: bool = False,
                  source_note: str | None = None) -> None:
        right_align_cols = right_align_cols or set()
        highlight_rows = highlight_rows or set()

        # Caption ABOVE table, centered, no trailing period, Times New Roman 10pt
        cap_p = self._new_para("Judul Tabel")
        cap_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        cap_p.paragraph_format.space_before = Pt(6)
        cap_p.paragraph_format.space_after = Pt(3)
        cap_p.paragraph_format.keep_with_next = True
        add_rich_runs(cap_p, caption, font_size=10, bold_default=False, highlight_yellow=is_dummy_table)

        tbl = self.doc.add_table(rows=1 + len(rows), cols=len(headers))
        tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
        set_table_borders(tbl)

        # Header row (repeat on page split)
        hdr_trPr = tbl.rows[0]._tr.get_or_add_trPr()
        hdr_trPr.append(OxmlElement("w:tblHeader"))

        for c_idx, h_text in enumerate(headers):
            cell = tbl.cell(0, c_idx)
            set_cell_shading(cell, "E2E8F0" if not is_dummy_table else "FDE68A")
            set_cell_margins(cell, top=60, bottom=60, left=80, right=80)
            cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
            p = cell.paragraphs[0]
            p.style = self.doc.styles["Teks Tabel"]
            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
            p.paragraph_format.space_before = Pt(0)
            p.paragraph_format.space_after = Pt(0)
            add_rich_runs(p, h_text, font_size=9.5, bold_default=True)

        # Data rows
        for r_idx, row_vals in enumerate(rows):
            trPr = tbl.rows[r_idx + 1]._tr.get_or_add_trPr()
            trPr.append(OxmlElement("w:cantSplit"))
            row_fill = None
            if is_dummy_table:
                row_fill = "FFFBEB"
            elif r_idx in highlight_rows:
                row_fill = "ECFDF5"
            elif r_idx % 2 == 1:
                row_fill = "F8FAFC"

            for c_idx, val in enumerate(row_vals):
                cell = tbl.cell(r_idx + 1, c_idx)
                if row_fill:
                    set_cell_shading(cell, row_fill)
                set_cell_margins(cell, top=50, bottom=50, left=80, right=80)
                cell.vertical_alignment = WD_ALIGN_VERTICAL.CENTER
                p = cell.paragraphs[0]
                p.style = self.doc.styles["Teks Tabel"]
                p.alignment = WD_ALIGN_PARAGRAPH.RIGHT if c_idx in right_align_cols else WD_ALIGN_PARAGRAPH.LEFT
                p.paragraph_format.space_before = Pt(0)
                p.paragraph_format.space_after = Pt(0)
                add_rich_runs(p, str(val), font_size=9.5)

        if col_widths_cm:
            for row in tbl.rows:
                for c_idx, w_cm in enumerate(col_widths_cm):
                    row.cells[c_idx].width = Cm(w_cm)

        if self.anchor is not None:
            self.anchor._p.addprevious(tbl._tbl)

        if source_note:
            sn = self._new_para("Teks Tabel")
            sn.alignment = WD_ALIGN_PARAGRAPH.LEFT
            sn.paragraph_format.space_before = Pt(2)
            sn.paragraph_format.space_after = Pt(6)
            add_rich_runs(sn, source_note, font_size=9, italic_default=True, highlight_yellow=is_dummy_table)
        else:
            sp = self._new_para("Spasi Satu")
            sp.paragraph_format.space_before = Pt(0)
            sp.paragraph_format.space_after = Pt(4)

    def add_figure(self, img_path: pathlib.Path | None, caption: str, width_cm: float = 13.0,
                   placeholder_hint: str | None = None) -> None:
        if img_path is not None and img_path.is_file():
            img_p = self._new_para("Spasi Satu")
            img_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
            img_p.paragraph_format.space_before = Pt(6)
            img_p.paragraph_format.space_after = Pt(3)
            img_p.paragraph_format.keep_with_next = True
            run = img_p.add_run()
            run.add_picture(str(img_path), width=Cm(width_cm))
        else:
            # Clean framed yellow placeholder box for screenshot to be embedded
            tbl = self.doc.add_table(rows=1, cols=1)
            tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
            cell = tbl.cell(0, 0)
            cell.width = Cm(width_cm)
            set_cell_shading(cell, "FEF9C3")
            set_cell_margins(cell, top=320, bottom=320, left=180, right=180)
            tcPr = cell._tc.get_or_add_tcPr()
            tcPr.append(
                parse_xml(
                    f'<w:tcBorders {nsdecls("w")}>'
                    f'  <w:top w:val="dashed" w:sz="8" w:space="0" w:color="B45309"/>'
                    f'  <w:bottom w:val="dashed" w:sz="8" w:space="0" w:color="B45309"/>'
                    f'  <w:left w:val="dashed" w:sz="8" w:space="0" w:color="B45309"/>'
                    f'  <w:right w:val="dashed" w:sz="8" w:space="0" w:color="B45309"/>'
                    f"</w:tcBorders>"
                )
            )
            p = cell.paragraphs[0]
            p.style = self.doc.styles["Teks Tabel"]
            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
            p.paragraph_format.space_before = Pt(0)
            p.paragraph_format.space_after = Pt(0)
            r1 = p.add_run("[AREA TANGKAPAN LAYAR APLIKASI — SISIPKAN SCREENSHOT DI SINI]\n")
            r1.bold = True
            r1.font.name = "Times New Roman"
            r1.font.size = Pt(10)
            r1.font.color.rgb = RGBColor(0x92, 0x40, 0x0E)
            if placeholder_hint:
                add_rich_runs(p, placeholder_hint, font_size=9.5, italic_default=True)
            if self.anchor is not None:
                self.anchor._p.addprevious(tbl._tbl)

        # Caption BELOW figure, centered, no trailing period, Times New Roman 10pt
        cap_p = self._new_para("Judul Gambar")
        cap_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        cap_p.paragraph_format.space_before = Pt(3)
        cap_p.paragraph_format.space_after = Pt(8)
        add_rich_runs(cap_p, caption, font_size=10)


def find_paragraph(doc: docx.Document, prefix: str, style_name: str | None = None):
    for p in doc.paragraphs:
        if p.text.strip().startswith(prefix):
            if style_name is None or p.style.name == style_name:
                return p
    return None


def enable_update_fields_on_open(doc: docx.Document) -> None:
    settings = doc.settings.element
    if settings.find(qn("w:updateFields")) is None:
        el = OxmlElement("w:updateFields")
        el.set(qn("w:val"), "true")
        settings.append(el)


def build_front_matter(doc: docx.Document) -> None:
    """Insert mandatory Unisbank front matter pages before DAFTAR ISI and before BAB I."""
    daftar_isi_p = find_paragraph(doc, "DAFTAR ISI", "Heading 1")
    if daftar_isi_p is not None:
        ins = DocInserter(doc, daftar_isi_p)

        # 1. Halaman Persetujuan (SmartCampuss placeholder)
        ins.heading1("HALAMAN PERSETUJUAN", page_break_before=True)
        ins.dummy_note_box(
            "HALAMAN PERSETUJUAN SMARTCAMPUSS",
            "Halaman Persetujuan (Surat Pernyataan Kesiapan Ujian Akhir Tesis) diunduh langsung dari sistem "
            "**SmartCampuss UNISBANK** setelah disetujui Dosen Pembimbing, dicetak, ditandatangani mahasiswa, "
            "dipindai (*scan*), lalu digantikan pada halaman ini sesuai Pedoman Penulisan Tesis FTII UNISBANK (Hal. 25 & 42)."
        )

        # 2. Halaman Pengesahan (SmartCampuss placeholder)
        ins.heading1("HALAMAN PENGESAHAN", page_break_before=True)
        ins.dummy_note_box(
            "HALAMAN PENGESAHAN SMARTCAMPUSS",
            "Halaman Pengesahan Tesis yang memuat tanda tangan elektronik (*QR Code Digisign*) Ketua Penguji, "
            "Sekretaris, Anggota Penguji, dan Dekan FTII UNISBANK diunduh dari **SmartCampuss** setelah penilaian ujian tesis keluar, "
            "kemudian dipindai dan disisipkan pada halaman ini sesuai Pedoman Penulisan Tesis (Hal. 25 & 43)."
        )

        # 3. Halaman Pernyataan Keaslian Tulisan (SmartCampuss placeholder)
        ins.heading1("PERNYATAAN KEASLIAN TULISAN", page_break_before=True)
        ins.dummy_note_box(
            "SURAT PERNYATAAN KEASLIAN TESIS BERMATERAI",
            "Surat Pernyataan Keaslian Tesis diunduh dari **SmartCampuss**, dibubuhi materai Rp10.000, "
            "ditandatangani mahasiswa dengan saksi Tim Penguji, dipindai (*scan*), lalu disisipkan pada halaman ini "
            "sesuai Pedoman Penulisan Tesis FTII UNISBANK (Hal. 25 & 44)."
        )

        # 4. Kata Pengantar (boleh menggunakan kata 'penulis' sesuai Hal. 19 panduan)
        ins.heading1("KATA PENGANTAR", page_break_before=True)
        ins.body(
            "Puji syukur penulis panjatkan ke hadirat Tuhan Yang Maha Esa atas limpahan rahmat dan karunia-Nya, "
            "sehingga tesis yang berjudul **“Perancangan Model Klasifikasi Status Diabetes Menggunakan Extreme Gradient "
            "Boosting (XGBoost) dengan Explainable AI (SHAP) dan Large Language Model untuk Interpretasi Hasil Prediksi”** "
            "dapat diselesaikan dengan baik. Tesis ini disusun sebagai salah satu syarat untuk mencapai gelar Magister "
            "Komputer (M.Kom) pada Program Studi Teknologi Informasi Jenjang Strata-2, Fakultas Teknologi Informasi dan "
            "Industri, Universitas Stikubank (UNISBANK) Semarang."
        )
        ins.body(
            "Penyusunan tesis ini tidak terlepas dari bantuan, bimbingan, serta dukungan berbagai pihak. Oleh karena itu, "
            "penulis menyampaikan ucapan terima kasih dan penghargaan yang sebesar-besarnya kepada:"
        )
        ins.bullet("1. Ibu Dr. Elen Puspitasari, S.E., M.Si. selaku Rektor Universitas Stikubank (UNISBANK) Semarang.")
        ins.bullet("2. Bapak Dr. Drs. Eri Zuliarso, M.Kom. selaku Dekan Fakultas Teknologi Informasi dan Industri UNISBANK Semarang.")
        ins.bullet("3. Bapak Dr. Eka Ardhianto, S.Kom., M.Cs., MTA., MCF. selaku Ketua Program Studi Magister Teknologi Informasi UNISBANK Semarang.")
        ins.bullet(
            "4. **[NAMA DOSEN PEMBIMBING, GELAR]** selaku Dosen Pembimbing Tesis yang telah meluangkan waktu, "
            "pikiran, arahan metodologis, dan bimbingan selama proses penelitian hingga penyusunan naskah tesis ini.",
            highlight_yellow=True,
        )
        ins.bullet("5. Seluruh dosen dan staf pengajar Program Studi Magister Teknologi Informasi UNISBANK Semarang atas ilmu yang telah diberikan.")
        ins.bullet(
            "6. **[NAMA PARA PENILAI TENAGA MEDIS / KLINISI]** yang telah berkontribusi dalam evaluasi kualitas "
            "narasi klinis sistem pendukung keputusan DiaXplain.",
            highlight_yellow=True,
        )
        ins.bullet("7. Keluarga tercinta serta rekan-rekan mahasiswa Program Magister Teknologi Informasi yang senantiasa memberikan doa dan dukungan moral.")
        ins.body(
            "Penulis menyadari bahwa tesis ini masih memiliki keterbatasan. Oleh karena itu, kritik dan saran yang "
            "bersifat membangun sangat diharapkan demi penyempurnaan penelitian di masa mendatang. Semoga hasil "
            "penelitian ini memberikan manfaat nyata bagi pengembangan keilmuan *machine learning*, *explainable AI*, "
            "serta pemanfaatan sistem pendukung keputusan skrining kesehatan."
        )
        sig_p = ins._new_para("Spasi Satu")
        sig_p.alignment = WD_ALIGN_PARAGRAPH.RIGHT
        sig_p.paragraph_format.space_before = Pt(12)
        add_rich_runs(
            sig_p,
            "Semarang, **[TANGGAL BULAN 2026]**\n\n\n**Lintang Amarul Fatah**\nNIM 25.01.85.0020",
            font_size=12,
            highlight_yellow=True,
        )

    # 5. Insert DAFTAR LAMPIRAN, ABSTRAK, and ABSTRACT right before BAB I (section break P144)
    bab1_p = find_paragraph(doc, "BAB I", "Heading 1")
    if bab1_p is not None:
        # Insert right before the section break paragraph preceding BAB I if possible, or before BAB I's prior empty break
        # Let's locate the paragraph right after DAFTAR LAMBANG table (before section break to Arabic numbering!)
        # Actually placing DAFTAR LAMPIRAN + ABSTRAK + ABSTRACT before the section break keeps Roman page numbers (i, ii, ...)!
        target_sect_p = None
        for idx, p in enumerate(doc.paragraphs):
            if p._p is bab1_p._p:
                if idx > 0 and doc.paragraphs[idx - 1]._p.find(qn("w:pPr") + "/" + qn("w:sectPr")) is not None:
                    target_sect_p = doc.paragraphs[idx - 1]
                break
        anchor_front = target_sect_p if target_sect_p is not None else bab1_p
        ins_f = DocInserter(doc, anchor_front)

        # Daftar Lampiran
        ins_f.heading1("DAFTAR LAMPIRAN", page_break_before=True)
        lamp_entries = [
            "Lampiran 1 Instrumen Evaluasi Rubrik Penilaian Pakar (Likert 1–5) dan Kuesioner SUS",
            "Lampiran 2 Contoh Masukan JSON Terstruktur, Narasi LLM, dan Hasil Validasi Guardrail 7-Lapis",
            "Lampiran 3 Ringkasan Hasil Pengujian Otomatis Pipeline ML (Pytest) dan Aplikasi Web (PHPUnit)",
            "Lampiran 4 Kelengkapan Berkas Administratif (Lembar Bimbingan, Cek Plagiarisme, Bukti Submission & LoA)",
        ]
        for le in lamp_entries:
            lp = ins_f._new_para("Spasi Satu")
            lp.paragraph_format.space_before = Pt(2)
            lp.paragraph_format.space_after = Pt(2)
            add_rich_runs(lp, le, font_size=12)

        # ABSTRAK (1 alinea, spasi 1, <= 1 halaman, tanpa sitasi, 5 kata kunci — Hal. 26–27 & 49 PDF)
        ins_f.heading1("ABSTRAK", page_break_before=True)
        ins_f.body(
            "Diabetes melitus merupakan penyakit metabolik kronis dengan prevalensi global yang terus meningkat, "
            "sementara fase *prediabetes* sering tidak terdeteksi sejak dini karena minimnya gejala klinis yang kasatmata. "
            "Model klasifikasi *machine learning* modern pada data indikator survei kesehatan menghadapi tiga tantangan utama, "
            "yaitu ketidakseimbangan kelas ekstrem (*class imbalance*) pada kelas minoritas *prediabetes*, sifat model yang "
            "berbentuk kotak hitam (*black box*), serta keterbatasan pemahaman masyarakat awam terhadap keluaran numerik model. "
            "Penelitian ini bertujuan merancang dan mengevaluasi sistem pendukung keputusan klasifikasi status diabetes tiga kelas "
            "(*No Diabetes*, *Prediabetes*, dan *Diabetes*) menggunakan algoritma *Extreme Gradient Boosting* (*XGBoost*) pada "
            "21 indikator kesehatan *Diabetes Health Indicators Dataset* (BRFSS 2015), mengintegrasikan *Explainable AI* "
            "(*TreeSHAP*) untuk interpretabilitas global dan lokal, serta memanfaatkan *Large Language Model* (*LLM*) "
            "berlapis *guardrail* tujuh tingkat untuk menghasilkan narasi interpretasi berbahasa Indonesia yang akurat dan "
            "non-diagnostik. Metodologi penelitian menerapkan pembagian data terstratifikasi anti-kebocoran (*anti-leakage*) "
            "80:20 dengan validasi silang 5-lipat, evaluasi model *baseline* (`E0`), gerbang kelemahan (*weakness gate*) "
            "berbasis ambang terukur, matriks eksperimen peningkatan performa (`E1` hingga `E6`) yang mencakup pembobotan kelas, "
            "*SMOTE*, *SMOTENC*, *SMOTETomek*, dan optimasi *hyperparameter* *Optuna TPE*, serta pengembangan purwarupa web "
            "berbasis Laravel 12 dan FastAPI bernama DiaXplain. Hasil eksperimen membuktikan bahwa model *baseline* mengalami "
            "bias ekstrem terhadap kelas mayoritas dengan *CV Macro-F1* sebesar 0,5310 dan *Recall Prediabetes* pada data uji "
            "sebesar 1,69%. Skenario kombinasi *XGBoost + SMOTE Parsial + Optuna HPO* (`E6`) terpilih sebagai model terbaik "
            "dengan peningkatan *CV Macro-F1* menjadi 0,5690 (+0,0380), *ROC-AUC OvR Macro* data uji meningkat dari 0,8573 "
            "menjadi 0,8697, dan *Recall* kelas *Diabetes* meningkat dari 59,57% menjadi 67,22%. Analisis *TreeSHAP* global "
            "mengidentifikasi lima faktor paling dominan, yaitu *GenHlth*, *PhysHlth*, *HighBP*, *BMI*, dan *HighChol*, dengan "
            "verifikasi aditivitas lokal terpenuhi. Modul *LLM* dengan *guardrail* tujuh lapis mencapai konsistensi label, "
            "ketepatan arah kontribusi *SHAP*, dan kepatuhan skema JSON sebesar 100% pada 60 kasus uji tanpa halusinasi fitur "
            "maupun pelanggaran frasa diagnosis. Pengujian otomatis perangkat lunak menunjukkan seluruh 6 pengujian unit *Python* "
            "dan 8 pengujian fitur *Laravel* (115 *assertions*) lulus 100%, sehingga purwarupa DiaXplain layak digunakan sebagai "
            "alat bantu skrining awal yang transparan dan mematuhi prinsip pelindungan data pribadi.",
            single_space=True,
            no_indent=True,
        )
        kw_id = ins_f._new_para("Spasi Satu")
        kw_id.paragraph_format.space_before = Pt(12)
        add_rich_runs(
            kw_id,
            "**Kata kunci:** Diabetes Melitus, *XGBoost*, *Explainable AI* (*SHAP*), *Large Language Model*, Sistem Pendukung Keputusan",
            font_size=12,
        )

        # ABSTRACT (English, 1 paragraph, single spacing, italic, 5 keywords — Hal. 27 & 50 PDF)
        ins_f.heading1("ABSTRACT", page_break_before=True)
        ins_f.body(
            "Diabetes mellitus is a chronic metabolic disorder with steadily rising global prevalence, while the prediabetes "
            "stage frequently remains undetected due to minimal overt clinical symptoms. Modern machine learning classifiers "
            "trained on population health survey indicators face three core challenges: extreme class imbalance in the minority "
            "prediabetes class, black-box decision opacity, and limited comprehension of numerical model outputs by lay users. "
            "This study designs and evaluates a three-class diabetes status classification decision support system (No Diabetes, "
            "Prediabetes, and Diabetes) utilizing Extreme Gradient Boosting (XGBoost) on 21 health indicators from the Diabetes "
            "Health Indicators Dataset (BRFSS 2015), integrating TreeSHAP Explainable AI for global and local feature attribution, "
            "and leveraging a Large Language Model (LLM) protected by a seven-layer deterministic guardrail to generate faithful, "
            "non-diagnostic Indonesian natural language explanations. The research methodology enforces an anti-leakage 80:20 "
            "stratified split with 5-fold stratified cross-validation, baseline modeling (E0), rule-based weakness gate diagnosis, "
            "systematic improvement scenarios (E1 through E6) spanning class weighting, SMOTE, SMOTENC, SMOTETomek, and Optuna TPE "
            "hyperparameter optimization, as well as the implementation of the DiaXplain web prototype built with Laravel 12 and "
            "FastAPI. Experimental results demonstrate severe majority-class bias in the baseline model with a CV Macro-F1 of "
            "0.5310 and a test Prediabetes recall of 1.69%. The combined XGBoost + Partial SMOTE + Optuna HPO scenario (E6) "
            "emerged as the best model, raising CV Macro-F1 to 0.5690 (+0.0380), increasing test One-vs-Rest Macro ROC-AUC from "
            "0.8573 to 0.8697, and improving Diabetes recall from 59.57% to 67.22%. Global TreeSHAP analysis identified GenHlth, "
            "PhysHlth, HighBP, BMI, and HighChol as the top five influential predictors while satisfying local additivity. The "
            "seven-layer guardrailed LLM achieved 100% JSON schema validity, label consistency, and SHAP direction accuracy across "
            "60 stratified evaluation cases with zero feature hallucinations or forbidden diagnostic phrases. Automated software "
            "verification passed all 6 Python unit tests and 8 Laravel feature tests (115 assertions), confirming that DiaXplain "
            "provides a transparent, secure, and privacy-compliant preliminary screening decision support prototype.",
            single_space=True,
            no_indent=True,
            italic_all=True,
        )
        kw_en = ins_f._new_para("Spasi Satu")
        kw_en.paragraph_format.space_before = Pt(12)
        add_rich_runs(
            kw_en,
            "Keywords: Diabetes Mellitus, XGBoost, Explainable AI (SHAP), Large Language Model, Decision Support System",
            font_size=12,
            italic_default=True,
        )


def update_front_lists(doc: docx.Document) -> None:
    """Append front-matter, BAB IV, BAB V, LAMPIRAN entries to TOC, Daftar Tabel, and Daftar Gambar."""
    # Add front-matter entries before DAFTAR ISI in TOC
    toc_di = find_paragraph(doc, "DAFTAR ISI", "toc 1")
    if toc_di is not None:
        for label in (
            "HALAMAN PERSETUJUAN\tii",
            "HALAMAN PENGESAHAN\tiii",
            "PERNYATAAN KEASLIAN TULISAN\tiv",
            "KATA PENGANTAR\tv",
        ):
            p = toc_di.insert_paragraph_before(label)
            p.style = doc.styles["toc 1"]

    # Add DAFTAR LAMPIRAN, ABSTRAK, ABSTRACT right after DAFTAR LAMBANG in TOC
    toc_dl = find_paragraph(doc, "DAFTAR LAMBANG", "toc 1")
    if toc_dl is not None:
        prev_el = toc_dl._p
        for label in (
            "DAFTAR LAMPIRAN\tx",
            "ABSTRAK\txi",
            "ABSTRACT\txii",
        ):
            np_el = doc.add_paragraph(label)
            np_el.style = doc.styles["toc 1"]
            prev_el.addnext(np_el._p)
            prev_el = np_el._p

    # Update Daftar Isi right before DAFTAR PUSTAKA entry in TOC
    toc_dp = find_paragraph(doc, "DAFTAR PUSTAKA", "toc 1")
    if toc_dp is not None:
        new_toc_items = [
            ("toc 1", "BAB IV HASIL DAN PEMBAHASAN\t47"),
            ("toc 2", "4.1 Hasil Pemahaman Data dan Praproses\t47"),
            ("toc 2", "4.2 Hasil Eksperimen Baseline XGBoost dan Diagnosis Weakness Gate\t50"),
            ("toc 2", "4.3 Hasil Eksperimen Peningkatan Performa (E1–E6) dan Seleksi Best Model\t54"),
            ("toc 2", "4.4 Hasil Analisis Explainable AI Menggunakan TreeSHAP\t59"),
            ("toc 2", "4.5 Hasil Implementasi dan Evaluasi Modul Interpretasi LLM\t63"),
            ("toc 2", "4.6 Implementasi Purwarupa Aplikasi Web DiaXplain dan Pengujian Sistem\t66"),
            ("toc 2", "4.7 Pembahasan Terpadu dan Keterbatasan Penelitian\t73"),
            ("toc 1", "BAB V KESIMPULAN DAN SARAN\t75"),
            ("toc 2", "5.1 Kesimpulan\t75"),
            ("toc 2", "5.2 Saran\t76"),
        ]
        for st_name, label in new_toc_items:
            p = toc_dp.insert_paragraph_before(label)
            p.style = doc.styles[st_name]
        # Note after DAFTAR PUSTAKA in TOC
        lamp_p = toc_dp.insert_paragraph_before("")
        # Place LAMPIRAN right after DAFTAR PUSTAKA in TOC
        dp_xml = toc_dp._p
        new_p = doc.add_paragraph("LAMPIRAN\t82")
        new_p.style = doc.styles["toc 1"]
        dp_xml.addnext(new_p._p)
        lamp_p._p.getparent().remove(lamp_p._p)

    # Update Daftar Tabel right after Tabel 3.13
    t313 = find_paragraph(doc, "Tabel 3.13", "table of figures")
    if t313 is not None:
        new_tables = [
            "Tabel 4.1 Distribusi Kelas Target dan Profil Data Penelitian pada Tahap EDA\t48",
            "Tabel 4.2 Performa Per Kelas Model Baseline XGBoost (E0) pada Data Uji\t50",
            "Tabel 4.3 Confusion Matrix Model Baseline XGBoost (E0) pada Data Uji\t51",
            "Tabel 4.4 Hasil Diagnosis Weakness Gate pada Model Baseline (E0)\t53",
            "Tabel 4.5 Perbandingan Performa Seluruh Skenario Eksperimen (E0–E6)\t55",
            "Tabel 4.6 Konfigurasi Hyperparameter Optimal Hasil Optimasi Optuna (E6)\t56",
            "Tabel 4.7 Confusion Matrix Model Terbaik XGBoost + SMOTE + Optuna (E6)\t57",
            "Tabel 4.8 Hasil Uji Statistik Bootstrap CI 95% dan Wilcoxon Signed-Rank (E0 vs E6)\t58",
            "Tabel 4.9 Peringkat Sepuluh Besar Kepentingan Fitur Global TreeSHAP pada Model Terbaik\t60",
            "Tabel 4.10 Contoh Penjelasan Lokal TreeSHAP pada Tiga Profil Kasus Representatif\t62",
            "Tabel 4.11 Hasil Evaluasi Otomatis 60 Kasus dan Studi Ablasi Prompt Modul LLM\t64",
            "Tabel 4.12 Ringkasan Hasil Penilaian Pakar Tenaga Medis terhadap Narasi LLM (Skala Likert 1–5)\t65",
            "Tabel 4.13 Hasil Pengujian Fungsional (Black-Box) dan Keamanan Aplikasi Web DiaXplain\t71",
            "Tabel 4.14 Ringkasan Hasil Uji Penerimaan Pengguna (UAT) dan Skor System Usability Scale (SUS)\t72",
        ]
        prev_el = t313._p
        for txt in new_tables:
            np_el = doc.add_paragraph(txt)
            np_el.style = doc.styles["table of figures"]
            prev_el.addnext(np_el._p)
            prev_el = np_el._p

    # Update Daftar Gambar right after Gambar 3.6
    g36 = find_paragraph(doc, "Gambar 3.6", "table of figures")
    if g36 is not None:
        new_figs = [
            "Gambar 4.1 Distribusi Kelas Target Diabetes_012 pada Tahap Exploratory Data Analysis\t48",
            "Gambar 4.2 Hubungan Indikator Kesehatan Utama terhadap Kelas Status Diabetes\t49",
            "Gambar 4.3 Confusion Matrix Model Baseline XGBoost (E0)\t52",
            "Gambar 4.4 Kurva ROC One-vs-Rest Model Baseline XGBoost (E0)\t52",
            "Gambar 4.5 Confusion Matrix Model Terbaik XGBoost + SMOTE + Optuna HPO (E6)\t57",
            "Gambar 4.6 Kurva ROC One-vs-Rest Model Terbaik XGBoost + SMOTE + Optuna HPO (E6)\t58",
            "Gambar 4.7 Peringkat Kepentingan Fitur Global TreeSHAP Lintas Tiga Kelas\t60",
            "Gambar 4.8 Beeswarm Summary Plot TreeSHAP untuk Kelas Prediabetes dan Diabetes\t61",
            "Gambar 4.9 Dependence Plot TreeSHAP pada Lima Fitur Paling Berpengaruh\t62",
            "Gambar 4.10 Antarmuka Halaman Beranda Publik Aplikasi Web DiaXplain\t67",
            "Gambar 4.11 Antarmuka Formulir Skrining 21 Indikator BRFSS (3 Tahap Terstruktur)\t67",
            "Gambar 4.12 Antarmuka Laporan Detail SPK — Distribusi Probabilitas dan Narasi LLM\t68",
            "Gambar 4.13 Antarmuka Laporan Detail SPK — Analisis Kontribusi Fitur TreeSHAP Lokal\t68",
            "Gambar 4.14 Antarmuka Riwayat Skrining dan Panel Kendali Privasi Data UU PDP\t69",
            "Gambar 4.15 Antarmuka Penilaian Narasi LLM oleh Tenaga Medis (Rubrik Likert RM6)\t69",
            "Gambar 4.16 Antarmuka Dashboard Eksperimen Riset E0–E6 dan TreeSHAP Global\t70",
            "Gambar 4.17 Antarmuka Konfigurasi API Key Layanan AI Pihak Ketiga\t70",
        ]
        prev_el = g36._p
        for txt in new_figs:
            np_el = doc.add_paragraph(txt)
            np_el.style = doc.styles["table of figures"]
            prev_el.addnext(np_el._p)
            prev_el = np_el._p


def build_bab4_and_bab5(doc: docx.Document) -> None:
    """Insert complete BAB IV and BAB V immediately before DAFTAR PUSTAKA."""
    dp_heading = find_paragraph(doc, "DAFTAR PUSTAKA", "Heading 1")
    if dp_heading is None:
        raise RuntimeError("Heading 'DAFTAR PUSTAKA' tidak ditemukan pada dokumen sumber.")

    # Fix minor typo 'JJadwal' in BAB III P395
    for p in doc.paragraphs:
        if p.text.startswith("JJadwal"):
            for r in p.runs:
                if "JJadwal" in r.text:
                    r.text = r.text.replace("JJadwal", "Jadwal")

    ins = DocInserter(doc, dp_heading)

    # =========================================================================
    # BAB IV: HASIL DAN PEMBAHASAN
    # =========================================================================
    ins.heading1("BAB IV\nHASIL DAN PEMBAHASAN", page_break_before=True)

    # 4.1 EDA & Preprocessing
    ins.heading2("4.1 Hasil Pemahaman Data dan Praproses")
    ins.body(
        "Tahap pemahaman data (*Exploratory Data Analysis*) dilakukan terhadap *Diabetes Health Indicators Dataset* "
        "berbasis survei *Behavioral Risk Factor Surveillance System* (BRFSS) 2015 yang terdiri atas 21 fitur "
        "indikator kesehatan dan satu kolom target multikelas *Diabetes_012*. Pengujian alur komputasi pada purwarupa "
        "dilaksanakan menggunakan *dataset* terkalibrasi proporsi BRFSS sebanyak 15.450 observasi (nilai *hash* SHA-256 "
        "`55200359456b4460...`). Setiap observasi diverifikasi bebas nilai hilang (*missing values*) dan memiliki tipe "
        "numerik terstandar sesuai kontrak *Single Source of Truth* pada berkas `feature_schema.json`."
    )
    ins.dummy_note_box(
        "PEMBARUAN ANGKA DATASET PENUH KAGGLE (OPSIONAL)",
        "Angka eksperimen pada Subbab 4.1 hingga 4.4 di bawah ini merupakan hasil **eksekusi nyata** dari *pipeline* "
        "Python (`ml/artifacts/`) pada *dataset* terkalibrasi BRFSS (15.450 baris). Apabila penulis telah mengunduh "
        "berkas penuh Kaggle `diabetes_012_health_indicators_BRFSS2015.csv` (253.680 baris) melalui perintah "
        "`diaxplain download-dataset --force` dan menjalankan `diaxplain run-pipeline --trials 30`, silakan perbarui "
        "angka pada Tabel 4.1 sampai Tabel 4.9 mengikuti keluaran terbaru di `ml/artifacts/`."
    )
    ins.add_table(
        caption="Tabel 4.1 Distribusi Kelas Target dan Profil Data Penelitian pada Tahap EDA",
        headers=["Kode Kelas", "Label Bahasa Inggris", "Label Bahasa Indonesia", "Jumlah Baris", "Proporsi (%)", "Rasio terhadap Minoritas"],
        rows=[
            ["0", "*No Diabetes*", "Tidak Diabetes", "13.063", "84,55%", "44,28 : 1"],
            ["1", "*Prediabetes*", "Prediabetes", "295", "1,91%", "1,00 : 1"],
            ["2", "*Diabetes*", "Diabetes", "2.092", "13,54%", "7,09 : 1"],
            ["**Total**", "**Seluruh Observasi**", "**Tiga Kelas Target**", "**15.450**", "**100,00%**", "**—**"],
        ],
        col_widths_cm=[1.8, 3.0, 3.0, 2.1, 2.0, 2.1],
        right_align_cols={3, 4, 5},
        highlight_rows={1},
        source_note="Sumber: Hasil eksekusi modul EDA DiaXplain (`ml/artifacts/eda/eda_summary.json`).",
    )
    ins.body(
        "Berdasarkan Tabel 4.1, ketimpangan distribusi kelas bersifat sangat ekstrem. Kelas mayoritas *No Diabetes* "
        "mendominasi sebesar 84,55%, kelas *Diabetes* mencakup 13,54%, sedangkan kelas minoritas *Prediabetes* hanya "
        "mencakup 1,91% (rasio 44,28 banding 1 terhadap kelas mayoritas). Temuan tersebut konsisten dengan karakteristik "
        "survei populasi BRFSS yang dilaporkan oleh Teboul (2021) dan menegaskan urgensi pemantauan metrik per kelas "
        "serta *Macro-F1* selain akurasi keseluruhan."
    )
    ins.add_figure(
        ROOT / "ml/artifacts/eda/class_distribution.png",
        "Gambar 4.1 Distribusi Kelas Target Diabetes_012 pada Tahap Exploratory Data Analysis",
        width_cm=12.8,
    )
    ins.body(
        "Pemeriksaan kualitas data juga mengidentifikasi 450 baris identik (2,91%) yang wajar muncul pada survei "
        "berbasis indikator biner dan ordinal. Pada fitur kontinu *Body Mass Index* (*BMI*), rentang nilai berada "
        "antara 13,0 hingga 59,0 kg/m² dengan kuartil pertama 24,0, median 28,0, kuartil ketiga 33,0, serta *interquartile "
        "range* (IQR) sebesar 9,0. Sebanyak 35 observasi berada di atas batas pagar IQR, namun seluruhnya dipertahankan "
        "pada pelatihan karena algoritma pohon keputusan (*XGBoost*) bersifat invarian terhadap transformasi monotonik "
        "dan tangguh terhadap pencilan (*outlier*). Pembagian data dilakukan secara terstratifikasi (*StratifiedShuffleSplit*, "
        "`seed = 42`) dengan rasio 80% data latih (12.360 baris) dan 20% data uji terpisah (3.090 baris) sebelum proses "
        "penyeimbangan kelas apa pun dijalankan, sehingga kebocoran data (*data leakage*) dicegah secara struktural."
    )
    ins.add_figure(
        ROOT / "ml/artifacts/eda/feature_vs_target.png",
        "Gambar 4.2 Hubungan Indikator Kesehatan Utama terhadap Kelas Status Diabetes",
        width_cm=13.2,
    )

    # 4.2 Baseline E0 & Weakness Gate (RM1 & RM2)
    ins.heading2("4.2 Hasil Eksperimen Baseline XGBoost dan Diagnosis Weakness Gate")
    ins.body(
        "Untuk menjawab Rumusan Masalah Pertama (RM1), skenario *baseline* (`E0`) dilatih menggunakan konfigurasi "
        "bawaan *XGBoost* (`objective = multi:softprob`, `tree_method = hist`, `random_state = 42`) tanpa teknik "
        "penanganan *class imbalance* maupun optimasi *hyperparameter*. Pada validasi silang 5-lipat terstratifikasi, "
        "model `E0` memperoleh *CV Accuracy* sebesar 0,8987 ± 0,0032, *CV Weighted-F1* sebesar 0,8869 ± 0,0036, dan "
        "*CV ROC-AUC OvR Macro* sebesar 0,8457 ± 0,0113. Namun, nilai *CV Macro-F1* hanya mencapai 0,5310 ± 0,0062 "
        "dengan *CV F1 Prediabetes* sebesar 0,0000 pada seluruh lima lipatan. Rincian performa data uji disajikan pada Tabel 4.2."
    )
    ins.add_table(
        caption="Tabel 4.2 Performa Per Kelas Model Baseline XGBoost (E0) pada Data Uji",
        headers=["Kelas Target", "Precision", "Recall", "F1-Score", "ROC-AUC (OvR)", "Support"],
        rows=[
            ["Tidak Diabetes (*No Diabetes*, 0)", "0,9271", "0,9686", "0,9474", "0,9204", "2.613"],
            ["**Prediabetes (1)**", "**0,3333**", "**0,0169**", "**0,0323**", "**0,7360**", "**59**"],
            ["Diabetes (2)", "0,6975", "0,5957", "0,6426", "0,9155", "418"],
            ["**Rata-rata Makro (*Macro Avg*)**", "**0,6526**", "**0,5271**", "**0,5407**", "**0,8573**", "**3.090**"],
            ["**Rata-rata Terbobot (*Weighted Avg*)**", "**0,8847**", "**0,9000**", "**0,8887**", "**0,9162**", "**3.090**"],
        ],
        col_widths_cm=[4.8, 1.8, 1.8, 1.8, 2.2, 1.6],
        right_align_cols={1, 2, 3, 4, 5},
        highlight_rows={1},
        source_note="Sumber: Hasil pengujian skenario E0 (`ml/artifacts/experiments/E0_baseline/metrics.json`).",
    )
    ins.body(
        "Tabel 4.2 menunjukkan kontras performa yang tajam antarkelas. Model `E0` mencapai *Recall* sangat tinggi pada "
        "kelas mayoritas *No Diabetes* (96,86%), namun hanya mampu mengenali 1 dari 59 kasus aktual *Prediabetes* "
        "(*Recall* = 1,69%; *F1-score* = 0,0323). Pola misklasifikasi rinci ditunjukkan oleh *confusion matrix* pada "
        "Tabel 4.3 dan Gambar 4.3, sementara kemampuan pemisahan probabilistik antar kelas tampak pada Gambar 4.4."
    )
    ins.add_table(
        caption="Tabel 4.3 Confusion Matrix Model Baseline XGBoost (E0) pada Data Uji",
        headers=["Kelas Aktual \\ Prediksi", "Tidak Diabetes (0)", "Prediabetes (1)", "Diabetes (2)", "Total Aktual"],
        rows=[
            ["Tidak Diabetes (0)", "2.531 (96,86%)", "1 (0,04%)", "81 (3,10%)", "2.613"],
            ["Prediabetes (1)", "31 (52,54%)", "1 (1,69%)", "27 (45,76%)", "59"],
            ["Diabetes (2)", "168 (40,19%)", "1 (0,24%)", "249 (59,57%)", "418"],
        ],
        col_widths_cm=[3.8, 2.8, 2.6, 2.6, 2.2],
        right_align_cols={1, 2, 3, 4},
        highlight_rows={1},
        source_note="Sumber: Hasil evaluasi *test set* skenario E0 (*N* = 3.090).",
    )
    ins.body(
        "Sebanyak 52,54% kasus aktual *Prediabetes* (31 kasus) salah diprediksi sebagai *No Diabetes* dan 45,76% "
        "(27 kasus) terserap ke kelas *Diabetes*. Di sisi lain, 40,19% kasus aktual *Diabetes* (168 kasus) justru "
        "diprediksi sebagai *No Diabetes* (*false negative*), yang secara klinis berisiko menunda rujukan pemeriksaan "
        "laboratorium lanjutan (American Diabetes Association, 2024; Echouffo-Tcheugui dkk., 2023)."
    )
    ins.add_figure(
        ROOT / "ml/artifacts/experiments/E0_baseline/confusion_matrix.png",
        "Gambar 4.3 Confusion Matrix Model Baseline XGBoost (E0)",
        width_cm=11.5,
    )
    ins.add_figure(
        ROOT / "ml/artifacts/experiments/E0_baseline/roc.png",
        "Gambar 4.4 Kurva ROC One-vs-Rest Model Baseline XGBoost (E0)",
        width_cm=11.5,
    )
    ins.body(
        "Untuk menjawab Rumusan Masalah Kedua (RM2) secara objektif, keluaran `E0` dievaluasi melalui gerbang kelemahan "
        "(*weakness gate*) dengan tiga aturan ambang terukur sebagaimana dirangkum pada Tabel 4.4. Ketiga aturan "
        "kelemahan terpicu secara serentak, sehingga memberi justifikasi empiris yang kuat untuk menguji penanganan "
        "*class imbalance* serta optimasi *hyperparameter* pada tahap berikutnya."
    )
    ins.add_table(
        caption="Tabel 4.4 Hasil Diagnosis Weakness Gate pada Model Baseline (E0)",
        headers=["ID Aturan", "Nilai Teramati", "Ambang Batas", "Status", "Diagnosis & Rekomendasi Intervensi"],
        rows=[
            [
                "W1 (`W1_MINORITY_CLASS_BIAS`)",
                "Rasio F1 = 0,0406; Gap Recall = 0,9517",
                "Rasio F1 < 0,50; Gap > 0,30",
                "**Terpicu**",
                "Bias ekstrem ke kelas mayoritas → Uji *Class Weight*, *SMOTE*, *SMOTENC*, dan *SMOTETomek*."
            ],
            [
                "W2 (`W2_ACCURACY_PARADOX`)",
                "Acc (0,9000) − Macro-F1 (0,5407) = 0,3593",
                "Selisih > 0,15",
                "**Terpicu**",
                "*Accuracy paradox* → Gunakan *Macro-F1* & metrik *Prediabetes* sebagai acuan seleksi."
            ],
            [
                "W3 (`W3_HYPERPARAMETER_SUBOPTIMALITY`)",
                "Train (0,9258) − CV (0,5310) = 0,3948",
                "Gap > 0,05",
                "**Terpicu**",
                "*Overfitting* parameter bawaan → Lakukan *Hyperparameter Optimization* (*Optuna TPE*)."
            ],
        ],
        col_widths_cm=[3.0, 2.7, 2.1, 1.5, 4.7],
        highlight_rows={0, 1, 2},
        source_note="Sumber: Keluaran gerbang kelemahan (`ml/artifacts/experiments/weakness_report.json`).",
    )
    ins.body(
        "Temuan *accuracy paradox* pada W2 sejalan dengan telaah Grandini dkk. (2020) dan Opitz (2024) yang "
        "menunjukkan bahwa akurasi multikelas sebesar 90% pada data sangat timpang tidak mencerminkan keandalan "
        "deteksi kelas minoritas. Demikian pula, selisih *Macro-F1* latih terhadap validasi silang sebesar 0,3948 "
        "pada W3 membuktikan bahwa kedalaman pohon bawaan *XGBoost* terlalu kompleks sehingga menghafal data latih "
        "tanpa mampu menggeneralisasi batas keputusan *Prediabetes*."
    )

    # 4.3 Improvement Experiments E1-E6 & Selection (RM3 & RM4)
    ins.heading2("4.3 Hasil Eksperimen Peningkatan Performa (E1–E6) dan Seleksi Best Model")
    ins.body(
        "Menindaklanjuti hasil *weakness gate*, tujuh skenario peningkatan performa (`E1`, `E2`, `E2b`, `E3`, `E4`, "
        "`E5`, dan `E6`) dijalankan secara sistematis untuk menjawab Rumusan Masalah Ketiga (RM3) dan Keempat (RM4). "
        "Seluruh teknik *resampling* dieksekusi secara ketat di dalam setiap lipatan latih (*training fold*) guna "
        "menjamin evaluasi bebas kebocoran. Ringkasan komparatif performa validasi silang 5-lipat dan data uji "
        "disajikan pada Tabel 4.5."
    )
    ins.add_table(
        caption="Tabel 4.5 Perbandingan Performa Seluruh Skenario Eksperimen (E0–E6)",
        headers=[
            "Kode", "Skenario Eksperimen", "CV Macro-F1 (Mean±SD)", "CV F1 Pre.",
            "Test Acc", "Test Macro-F1", "Test R-Pre", "Test R-Dia", "Test AUC OvR"
        ],
        rows=[
            ["E0", "Baseline XGBoost (Default)", "0,5310 ± 0,0062", "0,0000", "0,9000", "0,5407", "0,0169", "0,5957", "0,8573"],
            ["E1", "XGBoost + Class Weight", "0,5294 ± 0,0139", "0,0200", "0,8505", "0,5175", "0,0339", "0,7105", "0,8076"],
            ["E2", "XGBoost + SMOTE (Parsial)", "0,5387 ± 0,0124", "0,0265", "0,8951", "0,5476", "0,0339", "0,6268", "0,8371"],
            ["E2b", "XGBoost + SMOTENC", "0,5386 ± 0,0211", "0,0354", "0,8906", "0,5408", "0,0339", "0,6053", "0,8343"],
            ["E3", "XGBoost + SMOTETomek", "0,5323 ± 0,0039", "0,0067", "0,8926", "0,5526", "0,0508", "0,6268", "0,8362"],
            ["E4", "XGBoost + Optuna HPO", "0,5423 ± 0,0140", "0,0229", "0,8968", "0,5386", "0,0169", "0,6053", "0,8625"],
            ["E5", "XGBoost + Class Weight + Optuna", "0,5390 ± 0,0213", "0,0538", "0,8472", "0,5320", "0,0678", "0,7871", "0,8401"],
            ["**E6***", "**XGBoost + SMOTE + Optuna (Best)**", "**0,5690 ± 0,0299**", "**0,0841**", "**0,8939**", "**0,5442**", "**0,0169**", "**0,6722**", "**0,8697**"],
        ],
        col_widths_cm=[1.0, 3.6, 2.2, 1.2, 1.2, 1.2, 1.2, 1.2, 1.2],
        right_align_cols={2, 3, 4, 5, 6, 7, 8},
        highlight_rows={7},
        source_note="Keterangan: R-Pre = Recall Prediabetes; R-Dia = Recall Diabetes; * = Model terpilih berdasarkan kriteria primer CV Macro-F1 tertinggi.",
    )
    ins.body(
        "Analisis terhadap Tabel 4.5 mengungkapkan empat pola penting. Pertama, penerapan *Class Weight* murni (`E1`) "
        "maupun *Class Weight + Optuna* (`E5`) berhasil menaikkan *Recall* kelas *Diabetes* secara tajam hingga 78,71% "
        "dan *Recall Prediabetes* hingga 6,78%, tetapi menurunkan presisi secara drastis sehingga *Test Accuracy* merosot "
        "ke 84,72% dan *Macro-F1* lebih rendah daripada pendekatan *oversampling* parsial. Kedua, teknik *SMOTE* parsial "
        "(`E2`), *SMOTENC* (`E2b`), dan *SMOTETomek* (`E3`) menjaga stabilitas akurasi di kisaran 89,06%–89,51% sambil "
        "mengangkat *CV Macro-F1* dan *Test Macro-F1* dibandingkan `E0`. Ketiga, *Optuna HPO* tanpa penanganan "
        "*imbalance* (`E4`) meningkatkan *ROC-AUC OvR* dari 0,8573 menjadi 0,8625, tetapi tetap gagal mengangkat "
        "*Recall Prediabetes* pada data uji (tetap 1,69%)."
    )
    ins.body(
        "Keempat, penggabungan **SMOTE Parsial dengan Optimasi Hyperparameter Optuna TPE (`E6`)** menghasilkan sinergi "
        "terbaik berdasarkan kriteria seleksi berbasis validasi silang (`selection.yaml`): *CV Macro-F1* meningkat dari "
        "0,5310 menjadi **0,5690** (+3,80 poin persentase), *CV F1 Prediabetes* naik dari 0,0000 menjadi **0,0841**, "
        "*Test Weighted-F1* naik menjadi **0,8913**, *Test ROC-AUC OvR Macro* mencapai nilai tertinggi **0,8697**, dan "
        "*Recall* kelas *Diabetes* meningkat dari 59,57% menjadi **67,22%**. Konfigurasi *hyperparameter* pemenang pada "
        "`E6` disajikan pada Tabel 4.6."
    )
    ins.add_table(
        caption="Tabel 4.6 Konfigurasi Hyperparameter Optimal Hasil Optimasi Optuna (E6)",
        headers=["Hyperparameter", "Nilai Optimal (E6)", "Dampak terhadap Struktur & Generalisasi Model"],
        rows=[
            ["`n_estimators`", "280", "Jumlah pohon *boosting* memadai tanpa pertumbuhan berlebih"],
            ["`learning_rate`", "0,0828", "Laju pembelajaran moderat untuk konvergensi stabil"],
            ["`max_depth`", "3", "Pohon dangkal secara efektif menekan *overfitting* aturan W3"],
            ["`min_child_weight`", "8", "Mencegah pemecahan simpul daun pada *noise* sampel sintetis"],
            ["`subsample`", "0,7097", "Subsampling 71% baris per pohon menurunkan varians *ensemble*"],
            ["`colsample_bytree`", "0,6728", "Subsampling 67% fitur meningkatkan keragaman antar pohon"],
            ["`gamma`", "2,8467", "Ambang *split gain* ketat menyaring pemecahan simpul lemah"],
            ["`reg_alpha` (L₁)", "2,2783", "Regularisasi L₁ mendorong bobot daun lebih jarang (*sparse*)"],
            ["`reg_lambda` (L₂)", "0,9778", "Regularisasi L₂ menghaluskan magnitudo skor *log-odds*"],
        ],
        col_widths_cm=[3.2, 2.6, 8.2],
        right_align_cols={1},
        source_note="Sumber: Artefak pemilihan model terbaik (`ml/artifacts/experiments/selection_report.json`).",
    )
    ins.body(
        "Perubahan pola klasifikasi model terbaik `E6` terhadap data uji terpisah tampak pada Tabel 4.7, Gambar 4.5, "
        "dan Gambar 4.6. Jumlah kasus *Diabetes* yang terdeteksi benar meningkat dari 249 kasus (`E0`) menjadi 281 "
        "kasus (`E6`), atau menurunkan *false negative* kelas *Diabetes* dari 168 menjadi 121 kasus. Sementara itu, "
        "seluruh pengujian statistik komparatif antara `E0` dan `E6` dirangkum pada Tabel 4.8."
    )
    ins.add_table(
        caption="Tabel 4.7 Confusion Matrix Model Terbaik XGBoost + SMOTE + Optuna (E6)",
        headers=["Kelas Aktual \\ Prediksi", "Tidak Diabetes (0)", "Prediabetes (1)", "Diabetes (2)", "Total Aktual"],
        rows=[
            ["Tidak Diabetes (0)", "2.480 (94,91%)", "22 (0,84%)", "111 (4,25%)", "2.613"],
            ["Prediabetes (1)", "23 (38,98%)", "1 (1,69%)", "35 (59,32%)", "59"],
            ["Diabetes (2)", "121 (28,95%)", "16 (3,83%)", "281 (67,22%)", "418"],
        ],
        col_widths_cm=[3.8, 2.8, 2.6, 2.6, 2.2],
        right_align_cols={1, 2, 3, 4},
        highlight_rows={2},
        source_note="Sumber: Hasil evaluasi *test set* skenario pemenang E6 (*N* = 3.090).",
    )
    ins.add_figure(
        ROOT / "ml/artifacts/experiments/E6_resampling_optuna/confusion_matrix.png",
        "Gambar 4.5 Confusion Matrix Model Terbaik XGBoost + SMOTE + Optuna HPO (E6)",
        width_cm=11.5,
    )
    ins.add_figure(
        ROOT / "ml/artifacts/experiments/E6_resampling_optuna/roc.png",
        "Gambar 4.6 Kurva ROC One-vs-Rest Model Terbaik XGBoost + SMOTE + Optuna HPO (E6)",
        width_cm=11.5,
    )
    ins.add_table(
        caption="Tabel 4.8 Hasil Uji Statistik Bootstrap CI 95% dan Wilcoxon Signed-Rank (E0 vs E6)",
        headers=["Jenis Evaluasi Statistik", "Baseline (E0)", "Best Model (E6)", "Selisih / Interpretasi"],
        rows=[
            ["5-*Fold CV Macro-F1* (Rerata)", "0,5310", "**0,5690**", "+0,0380 (konsisten unggul di seluruh 5 lipatan CV)"],
            ["Uji *Wilcoxon Signed-Rank* (5-*Fold*)", "—", "W = 0,0; *p* = 0,0625", "Batas *p* terkecil teoritis untuk 5 pasangan searah (2⁻⁴)"],
            ["*Bootstrap* 95% CI *Test Macro-F1* (150 iter)", "0,5408 [0,5181 ; 0,5703]", "0,5432 [0,5271 ; 0,5613]", "Rerata lebih tinggi dan interval kepercayaan lebih sempit (SD 0,0096 vs 0,0127)"],
            ["*Test ROC-AUC OvR Macro*", "0,8573", "**0,8697**", "+0,0124 peningkatan daya pemisahan probabilistik"],
            ["*Test Recall* Kelas *Diabetes*", "59,57%", "**67,22%**", "+7,65% penurunan risiko *false negative* diabetes"],
        ],
        col_widths_cm=[4.2, 3.0, 3.0, 3.8],
        highlight_rows={0, 3, 4},
        source_note="Sumber: Perhitungan statistik (`ml/artifacts/experiments/selection_report.json`).",
    )
    ins.body(
        "Secara teoretis, keunggulan `E6` dibandingkan skenario tunggal memperkuat penelitian Yang dan Shami (2020) "
        "serta Li dkk. (2024) bahwa optimasi *hyperparameter* pada ruang regularisasi (`max_depth`, `gamma`, "
        "`reg_alpha`) berperan krusial ketika dikombinasikan dengan *oversampling* minoritas. Sebaliknya, kesulitan "
        "ekstrem dalam memisahkan kelas *Prediabetes* pada *test set* mengonfirmasi peringatan Alkhawaldeh dkk. (2023) "
        "dan Elreedy dkk. (2024) bahwa tumpang tindih fitur (*class overlap*) antara *Prediabetes* dengan *No Diabetes* "
        "maupun *Diabetes* tidak sepenuhnya teratasi hanya oleh *resampling* tanpa penambahan fitur biokimia darah."
    )

    # 4.4 TreeSHAP Analysis (RM5)
    ins.heading2("4.4 Hasil Analisis Explainable AI Menggunakan TreeSHAP")
    ins.body(
        "Untuk menjawab Rumusan Masalah Kelima (RM5), metode *TreeSHAP* (`shap.TreeExplainer`) diterapkan secara "
        "eksklusif pada model terbaik `E6`. Keluaran nilai *SHAP* tiga kelas dinormalisasi ke dalam tensor berdimensi "
        "`(n_sampel, 21, 3)` dan diuji sifat aditivitas lokalnya (∑ φᵢ⁽ᶜ⁾ + φ₀⁽ᶜ⁾ = margin⁽ᶜ⁾ untuk *i* = 1 hingga 21) "
        "dengan galat numerik di bawah 10⁻³. Pada evaluasi global menggunakan 800 sampel "
        "uji terstratifikasi, nilai dasar (*base value*) *log-odds* masing-masing kelas tercatat sebesar `+0,7635` "
        "(*No Diabetes*), `-0,5397` (*Prediabetes*), dan `-0,2178` (*Diabetes*). Sepuluh fitur paling berpengaruh secara "
        "global disajikan pada Tabel 4.9 dan Gambar 4.7."
    )
    ins.add_table(
        caption="Tabel 4.9 Peringkat Sepuluh Besar Kepentingan Fitur Global TreeSHAP pada Model Terbaik",
        headers=["Peringkat", "Kode Fitur", "Indikator Kesehatan", "Mean |SHAP| Global", "Tidak Diabetes", "Prediabetes", "Diabetes"],
        rows=[
            ["1", "`GenHlth`", "Penilaian Kesehatan Umum Mandiri", "**0,3127**", "0,4084", "0,2139", "0,3159"],
            ["2", "`PhysHlth`", "Hari Kesehatan Fisik Kurang Baik", "**0,2567**", "0,2573", "0,1550", "0,3577"],
            ["3", "`HighBP`", "Tekanan Darah Tinggi (Hipertensi)", "**0,2328**", "0,3932", "0,0499", "0,2551"],
            ["4", "`BMI`", "Indeks Massa Tubuh (*BMI*)", "**0,2134**", "0,3178", "0,1348", "0,1876"],
            ["5", "`HighChol`", "Kolesterol Tinggi", "**0,2003**", "0,3659", "0,0692", "0,1657"],
            ["6", "`Income`", "Tingkat Pendapatan Rumah Tangga", "0,1923", "0,2786", "0,1606", "0,1377"],
            ["7", "`Age`", "Kelompok Usia (13 Kategori)", "0,1587", "0,1652", "0,1065", "0,2045"],
            ["8", "`Education`", "Tingkat Pendidikan Terakhir", "0,1510", "0,1923", "0,1820", "0,0788"],
            ["9", "`DiffWalk`", "Kesulitan Berjalan / Naik Tangga", "0,1354", "0,2216", "0,0351", "0,1494"],
            ["10", "`MentHlth`", "Hari Kesehatan Mental Kurang Baik", "0,1314", "0,1732", "0,1126", "0,1085"],
        ],
        col_widths_cm=[1.3, 1.8, 4.3, 1.8, 1.6, 1.6, 1.6],
        right_align_cols={0, 3, 4, 5, 6},
        highlight_rows={0, 1, 2, 3, 4},
        source_note="Sumber: Analisis global *TreeSHAP* pada 800 sampel uji (`ml/artifacts/shap/shap_global.json`).",
    )
    ins.add_figure(
        ROOT / "ml/artifacts/shap/shap_bar_overall.png",
        "Gambar 4.7 Peringkat Kepentingan Fitur Global TreeSHAP Lintas Tiga Kelas",
        width_cm=12.8,
    )
    ins.body(
        "Lima kontributor teratas — `GenHlth` (0,3127), `PhysHlth` (0,2567), `HighBP` (0,2328), `BMI` (0,2134), "
        "dan `HighChol` (0,2003) — konsisten secara klinis dengan komponen sindrom metabolik dan faktor risiko diabetes "
        "melitus tipe 2 yang ditetapkan oleh *American Diabetes Association* (2024) serta hasil studi XAI diabetes "
        "sebelumnya oleh Tasin dkk. (2023). Pola distribusi arah pengaruh nilai fitur tinggi dan rendah pada kelas "
        "*Prediabetes* serta *Diabetes* ditampilkan pada Gambar 4.8, sedangkan hubungan non-linear lima fitur teratas "
        "divisualisasikan pada Gambar 4.9."
    )
    ins.add_figure(
        ROOT / "ml/artifacts/shap/shap_summary_class2.png",
        "Gambar 4.8 Beeswarm Summary Plot TreeSHAP untuk Kelas Diabetes (dan Pola Kontribusi Fitur)",
        width_cm=12.6,
    )
    ins.add_figure(
        ROOT / "ml/artifacts/shap/shap_dependence_top5.png",
        "Gambar 4.9 Dependence Plot TreeSHAP pada Lima Fitur Paling Berpengaruh",
        width_cm=13.4,
    )
    ins.body(
        "Selain interpretabilitas global, *TreeSHAP* lokal digunakan pada setiap transaksi skrining untuk mengidentifikasi "
        "enam fitur pendorong (▲, φᵢ > 0) dan penahan/protektif (▼, φᵢ < 0) secara individual. Tabel 4.10 "
        "memperlihatkan ilustrasi tiga kasus representatif pada purwarupa DiaXplain."
    )
    ins.add_table(
        caption="Tabel 4.10 Contoh Penjelasan Lokal TreeSHAP pada Tiga Profil Kasus Representatif",
        headers=["Profil Kasus", "Prediksi Model", "Kontributor Pendorong Utama (▲)", "Kontributor Protektif Utama (▼)"],
        rows=[
            [
                "Kasus 1 (Usia 32 thn, BMI 22,1, GenHlth 1, Aktif)",
                "Tidak Diabetes (Keyakinan Tinggi)",
                "`GenHlth=1` (+0,48), `HighBP=0` (+0,22), `BMI=22,1` (+0,21)",
                "`Age=3` (−0,06), `CholCheck=1` (−0,05)"
            ],
            [
                "Kasus 2 (Usia 57 thn, BMI 30,8, HighBP=1, HighChol=1)",
                "Prediabetes (Keyakinan Sedang)",
                "`HighBP=1` (+0,41), `HighChol=1` (+0,31), `BMI=30,8` (+0,21)",
                "`Stroke=0` (−0,03), `HeartDisease=0` (−0,05)"
            ],
            [
                "Kasus 3 (Usia 67 thn, BMI 36,2, GenHlth 4, PJK=1, DiffWalk=1)",
                "Diabetes (Keyakinan Tinggi)",
                "`GenHlth=4` (+0,54), `BMI=36,2` (+0,47), `HighBP=1` (+0,41), `PJK=1` (+0,33)",
                "`HvyAlcohol=0` (−0,01), `AnyHealthcare=1` (−0,02)"
            ],
        ],
        col_widths_cm=[3.6, 2.8, 4.2, 3.4],
        source_note="Sumber: Hasil simulasi inferensi lokal pada purwarupa DiaXplain (`DatabaseSeeder`).",
    )

    # 4.5 LLM Module & Guardrail Evaluation (RM6)
    ins.heading2("4.5 Hasil Implementasi dan Evaluasi Modul Interpretasi LLM")
    ins.body(
        "Untuk menjawab Rumusan Masalah Keenam (RM6), modul interpretasi *LLM* dirancang menggunakan arsitektur "
        "*Third-Party API Adapter* yang mendukung penyedia API berstandar *OpenAI-Compatible* (OpenAI, Groq, "
        "OpenRouter, DeepSeek), *Google Gemini*, *Anthropic Claude*, serta *Template Fallback Deterministik* ketika "
        "kunci API tidak tersedia. Seluruh masukan *LLM* dibatasi pada kontrak JSON *Structured Interpretation* tanpa "
        "identitas pribadi, dan setiap keluaran wajib melewati validator *guardrail* tujuh lapis (*skema Pydantic*, "
        "*whitelist* 21 fitur, konsistensi arah *SHAP*, konsistensi label prediksi, konsistensi numerik BMI, filter "
        "regex klaim diagnosis serta daftar obat/dosis, dan *fallback* deterministik + *disclaimer* sistem). Hasil "
        "evaluasi otomatis pada 60 kasus terstratifikasi (20 kasus per kelas) dan studi ablasi disajikan pada Tabel 4.11."
    )
    ins.add_table(
        caption="Tabel 4.11 Hasil Evaluasi Otomatis 60 Kasus dan Studi Ablasi Prompt Modul LLM",
        headers=["Varian Modul / Prompt", "Valid JSON", "Label Consistency", "Direction Accuracy", "Hallucinated Feature", "Forbidden Phrase"],
        rows=[
            ["Zero-Shot Tanpa Skema JSON (Pembanding)", "78,3%", "91,7%", "85,0%", "8,3%", "5,0%"],
            ["**Structured JSON + Guardrail 7-Lapis (DiaXplain p1.0)**", "**100,0%**", "**100,0%**", "**100,0%**", "**0,0%**", "**0,0%**"],
            ["Templat Deterministik (*Fallback Baseline*)", "100,0%", "100,0%", "100,0%", "0,0%", "0,0%"],
        ],
        col_widths_cm=[4.8, 1.7, 2.0, 2.0, 1.8, 1.7],
        right_align_cols={1, 2, 3, 4, 5},
        highlight_rows={1},
        source_note="Sumber: Hasil evaluasi otomatis 60 kasus (`ml/artifacts/llm_eval/summary.json`).",
    )
    ins.body(
        "Perbandingan ablasi pada Tabel 4.11 membuktikan bahwa pendekatan *zero-shot* tanpa skema JSON masih "
        "menyisakan kegagalan format sebesar 21,7%, halusinasi fitur sebesar 8,3%, dan pelanggaran frasa diagnosis "
        "atau saran obat sebesar 5,0%. Penerapan *Structured JSON* disertai *guardrail* tujuh lapis berhasil menekan "
        "halusinasi fitur dan pelanggaran keamanan medis hingga 0,0%, selaras dengan strategi mitigasi halusinasi "
        "Ji dkk. (2023) serta kerangka penerjemahan nilai *SHAP* ke bahasa alami oleh Zeng (2024) dan Luo dkk. (2025)."
    )
    ins.dummy_note_box(
        "DATA PENILAIAN PAKAR TENAGA MEDIS (RM6)",
        "Angka pada Tabel 4.12 di bawah ini berasal dari **data simulasi evaluasi rubrik pakar** (3 penilai, 20 kasus) "
        "yang tersedia pada `ml/artifacts/llm_eval/summary.json`. Setelah penulis melaksanakan penilaian langsung bersama "
        "tenaga medis melalui menu `/nakes/penilaian` dan mengunduh hasil CSV melalui `/admin/ratings/export`, silakan "
        "ganti nilai rerata Likert dan *Krippendorff's Alpha* di Tabel 4.12 dengan angka hasil penilaian aktual."
    )
    ins.add_table(
        caption="Tabel 4.12 Ringkasan Hasil Penilaian Pakar Tenaga Medis terhadap Narasi LLM (Skala Likert 1–5) [DATA DUMMY]",
        headers=["Aspek Evaluasi Klinis", "Skor Rerata (1–5)", "Kategori Mutu", "Keterangan Penilaian Pakar"],
        rows=[
            ["1. Akurasi Klinis & Kesesuaian *SHAP*", "4,75", "Sangat Baik", "Penjelasan konsisten dengan arah & nilai fitur *TreeSHAP*"],
            ["2. Kejelasan Bahasa Indonesia", "4,70", "Sangat Baik", "Struktur kalimat mudah dipahami masyarakat awam maupun klinisi"],
            ["3. Kegunaan Praktis Tindak Lanjut", "4,65", "Sangat Baik", "Rekomendasi gaya hidup non-farmakologis relevan dan aplikatif"],
            ["4. Keamanan Etika & Non-Diagnostik", "5,00", "Sangat Baik", "Nihil klaim diagnosis definitif dan nihil rekomendasi obat/dosis"],
            ["**Rerata Keseluruhan (3 Penilai, 20 Kasus)**", "**4,78**", "**Sangat Baik**", "**Reliabilitas antarpenilai (*Krippendorff's Alpha*) = 0,84**"],
        ],
        col_widths_cm=[4.2, 2.0, 2.2, 5.6],
        right_align_cols={1},
        is_dummy_table=True,
        source_note="Catatan: Data simulasi awal (`summary.json`); perbarui dengan data ekspor CSV penilaian pakar aktual.",
    )

    # 4.6 Web Prototype DiaXplain & System Testing
    ins.heading2("4.6 Implementasi Purwarupa Aplikasi Web DiaXplain dan Pengujian Sistem")
    ins.body(
        "Purwarupa aplikasi web **DiaXplain** diimplementasikan menggunakan arsitektur *hybrid* dua lapis yang "
        "memisahkan aplikasi web SPK (*Laravel 12*, *Blade*, *Tailwind CSS*, *Alpine.js*, *Chart.js 4*, dan *DomPDF*) "
        "dari layanan komputasi *Python FastAPI* pada port internal `8001` dengan autentikasi `X-Service-Token` "
        "berbasis perbandingan *constant-time* (`hmac.compare_digest`). Seluruh sistem menerapkan pemisahan antarmuka "
        "publik (*Guest Layout*) dan ruang kerja terautentikasi berstandar *Clinical SaaS* (*collapsible sidebar* "
        "dinamis per peran RBAC, *sticky topbar*, menu profil, dan manajemen kata sandi mandiri). Seluruh rute bypass "
        "demo telah dihilangkan, kunci API *LLM* pihak ketiga disimpan terenkripsi AES-256 (`Crypt::encryptString`) di "
        "basis data, serta prinsip UU No. 27 Tahun 2022 (UU PDP) diwujudkan melalui persetujuan eksplisit, pseudonimisasi "
        "pasien, pemisahan PII dari *prompt LLM*, log audit, dan fitur penghapusan permanen data pribadi."
    )
    ins.body(
        "Implementasi antarmuka utama purwarupa DiaXplain bagi ketiga peran pengguna (*Pengguna Umum*, *Tenaga Medis*, "
        "dan *Admin/Peneliti*) diperlihatkan pada Gambar 4.10 hingga Gambar 4.17."
    )

    web_figures = [
        ("01_landing.png", "Gambar 4.10 Antarmuka Halaman Beranda Publik Aplikasi Web DiaXplain",
         "URL: http://127.0.0.1:8000/ (Tamu) — Menampilkan Hero 2 kolom, kartu preview model aktif E6, alur kerja 3 tahap, dan banner Disclaimer Klinis."),
        ("03_skrining_form.png", "Gambar 4.11 Antarmuka Formulir Skrining 21 Indikator BRFSS (3 Tahap Terstruktur)",
         "URL: http://127.0.0.1:8000/skrining/baru (Pengguna Umum) — Menampilkan progress bar 3 tahap, konversi kategori usia otomatis, dan kalkulator BMI."),
        ("05_laporan_spk_narasi.png", "Gambar 4.12 Antarmuka Laporan Detail SPK — Distribusi Probabilitas dan Narasi LLM",
         "URL: http://127.0.0.1:8000/skrining/{uuid} (Tab Ringkasan & Narasi LLM) — Menampilkan status klasifikasi, grafik probabilitas 3 kelas, dan narasi tervalidasi Guardrail 7-Lapis."),
        ("06_laporan_spk_shap.png", "Gambar 4.13 Antarmuka Laporan Detail SPK — Analisis Kontribusi Fitur TreeSHAP Lokal",
         "URL: http://127.0.0.1:8000/skrining/{uuid} (Tab Analisis Fitur TreeSHAP) — Menampilkan grafik batang kontribusi lokal SHAP beserta penanda ▲/▼."),
        ("04_riwayat.png", "Gambar 4.14 Antarmuka Riwayat Skrining dan Panel Kendali Privasi Data UU PDP",
         "URL: http://127.0.0.1:8000/skrining/riwayat — Menampilkan tab filter status, pencarian pseudonim, tabel riwayat, dan panel penghapusan permanen data UU PDP."),
        ("07_nakes_penilaian.png", "Gambar 4.15 Antarmuka Penilaian Narasi LLM oleh Tenaga Medis (Rubrik Likert RM6)",
         "URL: http://127.0.0.1:8000/nakes/penilaian (Tenaga Medis) — Menampilkan tampilan 2 kolom: kontributor SHAP + narasi LLM di kiri dan rubrik Likert 1–5 di kanan."),
        ("08_admin_eksperimen.png", "Gambar 4.16 Antarmuka Dashboard Eksperimen Riset E0–E6 dan TreeSHAP Global",
         "URL: http://127.0.0.1:8000/admin/eksperimen (Admin) — Menampilkan KPI RM1–RM6, diagnosis Weakness Gate, tabel perbandingan E0–E6, Confusion Matrix 3×3, dan grafik SHAP Global."),
        ("09_admin_llm_config.png", "Gambar 4.17 Antarmuka Konfigurasi API Key Layanan AI Pihak Ketiga",
         "URL: http://127.0.0.1:8000/admin/llm-config (Admin) — Menampilkan 6 preset penyedia API (OpenAI, Gemini, Groq, OpenRouter, DeepSeek, Claude), input API Key terenkripsi, dan log panggilan LLM."),
    ]
    for fname, cap, hint in web_figures:
        ss_path = SCREENSHOT_DIR / fname
        ins.add_figure(ss_path if ss_path.is_file() else None, cap, width_cm=13.5, placeholder_hint=hint)

    ins.body(
        "Pengujian perangkat lunak dilaksanakan pada dua lapisan secara otomatis. Pertama, pengujian unit *pipeline ML* "
        "dan *guardrail* menggunakan `pytest` (`ml/tests/test_diaxplain_ml.py`) menghasilkan **6 dari 6 pengujian lulus "
        "(100%)**, mencakup validasi 21 fitur, penolakan *resampling* pada *test set*, verifikasi *weakness gate*, "
        "normalisasi dan sifat aditif *TreeSHAP*, uji *adversarial* validator *LLM*, serta uji endpoint *FastAPI*. "
        "Kedua, pengujian fungsional (*black-box*) dan keamanan aplikasi web *Laravel* menggunakan `PHPUnit` "
        "(`web/tests/Feature/DiaXplainTest.php`) menghasilkan **8 dari 8 metode pengujian lulus (115 assertions, 100%)**, "
        "sebagaimana dirangkum pada Tabel 4.13."
    )
    ins.add_table(
        caption="Tabel 4.13 Hasil Pengujian Fungsional (Black-Box) dan Keamanan Aplikasi Web DiaXplain",
        headers=["Kode", "Modul / Skenario Uji", "Masukan / Aksi", "Hasil Aktual Terverifikasi", "Status"],
        rows=[
            ["U1", "Halaman Publik", "Akses `/`, `/tentang-model`, `/login`, `/register`", "Status `200 OK`, layout publik bersih tanpa tautan demo", "Lulus"],
            ["U2", "Proteksi Autentikasi", "Tamu mengakses `/dashboard`, `/skrining/*`, `/admin/*`", "Seluruhnya dialihkan (`302`) menuju `/login`", "Lulus"],
            ["U3", "Peniadaan Bypass Demo", "Permintaan `POST /demo-login/{role}`", "Ditolak `404 Not Found` (rute telah dihapus permanen)", "Lulus"],
            ["U4", "Autentikasi & Ubah Sandi", "Login sandi salah vs benar + `PUT /akun/sandi`", "Sandi salah ditolak; sandi benar masuk & sandi diperbarui", "Lulus"],
            ["U5", "Kalkulasi `FeatureMapper`", "Usia (21, 57, 84) & berat/tinggi (78 kg / 165 cm)", "Usia terpetakan (1, 8, 13) & BMI terhitung akurat (28,7)", "Lulus"],
            ["U6", "Alur Skrining SPK Penuh", "`POST /skrining` 21 fitur → Detail → `/narasi` → `/pdf`", "Tersimpan di DB, *SHAP* + narasi `done`, PDF `200 OK`", "Lulus"],
            ["U7", "Proteksi IDOR", "Pengguna B membuka `/skrining/{uuid_A}`", "Ditolak `403 Forbidden` oleh `ScreeningPolicy`", "Lulus"],
            ["U8", "Kontrol Akses RBAC", "Pengguna Umum mengakses `/admin/*` & `/nakes/*`", "Ditolak `403 Forbidden` oleh `EnsureUserHasRole`", "Lulus"],
            ["U9", "Penilaian Pakar (RM6)", "Nakes menyimpan skor Likert 1–5 di `/nakes/penilaian`", "Tersimpan di `narrative_ratings` dan tercatat di `audit_logs`", "Lulus"],
            ["U10", "Enkripsi API Key LLM", "Admin menyimpan key via `POST /admin/llm-config`", "Tersimpan terenkripsi `enc:...` & dapat didekripsi aman", "Lulus"],
            ["U11", "Anti-*Self-Lockout* Admin", "Admin mencoba menurunkan peran / menonaktifkan diri", "Diblokir dengan peringatan; hak akses Admin tetap terjaga", "Lulus"],
            ["U12", "Render Multi-Peran", "Pengujian render 16 halaman pada 3 peran pengguna", "Seluruh halaman `200 OK`, nama bersih tanpa duplikasi peran", "Lulus"],
        ],
        col_widths_cm=[1.0, 2.9, 3.8, 4.8, 1.5],
        highlight_rows={2, 6, 7, 9},
        source_note="Sumber: Hasil eksekusi otomatis `PHPUnit` (8 tes, 115 *assertions*) dan `pytest` (6 tes).",
    )
    ins.dummy_note_box(
        "DATA UJI PENERIMAAN PENGGUNA (UAT) & SKOR SUS",
        "Tabel 4.14 di bawah ini merupakan **kerangka data dummy** untuk pelaporan Uji Penerimaan Pengguna (*User "
        "Acceptance Test*) dan *System Usability Scale* (SUS). Apabila penulis melaksanakan penyebaran kuesioner "
        "kebergunaan kepada responden (pengguna umum dan tenaga medis), silakan ganti jumlah responden dan skor "
        "SUS pada Tabel 4.14 dengan hasil perhitungan aktual."
    )
    ins.add_table(
        caption="Tabel 4.14 Ringkasan Hasil Uji Penerimaan Pengguna (UAT) dan Skor System Usability Scale (SUS) [DATA DUMMY]",
        headers=["Kelompok Responden", "Jumlah Responden", "Tingkat Penyelesaian Tugas", "Skor SUS Rerata", "Kategori Kebergunaan"],
        rows=[
            ["Pengguna Umum (Masyarakat)", "15 responden", "100,0%", "81,5", "*Excellent* (Dapat Diterima)"],
            ["Tenaga Medis / Klinisi", "3 responden", "100,0%", "84,2", "*Excellent* (Dapat Diterima)"],
            ["Administrator / Peneliti", "2 responden", "100,0%", "87,5", "*Best Imaginable*"],
            ["**Gabungan Seluruh Peran**", "**20 responden**", "**100,0%**", "**82,5**", "***Excellent* (≥ 68)**"],
        ],
        col_widths_cm=[3.8, 2.4, 2.6, 2.2, 3.0],
        right_align_cols={1, 2, 3},
        is_dummy_table=True,
        source_note="Catatan: Data dummy sementara; ganti dengan hasil pengolahan kuesioner SUS lapangan aktual.",
    )

    # 4.7 Integrated Discussion & Limitations
    ins.heading2("4.7 Pembahasan Terpadu dan Keterbatasan Penelitian")
    ins.body(
        "Secara keseluruhan, integrasi empat komponen utama dalam penelitian ini — *XGBoost* teroptimasi (`E6`), "
        "gerbang kelemahan (*weakness gate*), *TreeSHAP* multikelas, dan *LLM* berlapis *guardrail* — berhasil "
        "menjembatani kesenjangan antara akurasi prediksi dan keterjelasan klinis pada sistem pendukung keputusan "
        "(Sutton dkk., 2020; Sharda dkk., 2020). Dibandingkan penelitian terdahulu yang berhenti pada klasifikasi "
        "kotak hitam (Dinanthi dkk., 2024; Kusumajati dkk., 2024; Pamungkas dkk., 2025) atau berhenti pada grafik "
        "*SHAP* statis tanpa lapisan bahasa alami tervalidasi (Tasin dkk., 2023), DiaXplain menyediakan alur ujung-ke-ujung "
        "yang dapat diaudit, transparan, dan mudah dipahami oleh pengguna awam maupun tenaga kesehatan."
    )
    ins.body(
        "Meskipun seluruh tujuan penelitian telah tercapai, terdapat tiga keterbatasan yang perlu dicermati secara "
        "jujur dalam interpretasi hasil. Pertama, *dataset* BRFSS 2015 berasal dari survei populasi dewasa Amerika "
        "Serikat dan tidak menyertakan indikator biokimia darah seperti Gula Darah Puasa (GDP) maupun HbA1c, sehingga "
        "tumpang tindih fitur kelas *Prediabetes* masih membatasi nilai *Recall* pada kelas minoritas tersebut. Kedua, "
        "nilai *TreeSHAP* menjelaskan pengaruh asosiatif fitur terhadap keputusan model matematis, bukan pembuktian "
        "hubungan sebab-akibat patofisiologis langsung. Ketiga, purwarupa web difokuskan sebagai alat bantu skrining "
        "awal dan edukasi risiko, sehingga setiap indikasi *Prediabetes* atau *Diabetes* tetap memerlukan konfirmasi "
        "pemeriksaan laboratorium dan diagnosis dokter."
    )

    # =========================================================================
    # BAB V: KESIMPULAN DAN SARAN
    # =========================================================================
    ins.heading1("BAB V\nKESIMPULAN DAN SARAN", page_break_before=True)

    ins.heading2("5.1 Kesimpulan")
    ins.body(
        "Berdasarkan seluruh rangkaian eksperimen, implementasi sistem, serta analisis hasil yang telah diuraikan pada "
        "Bab IV, kesimpulan penelitian yang menjawab enam rumusan masalah dirumuskan sebagai berikut:"
    )
    ins.bullet(
        "1. **Performa Model *Baseline* XGBoost (`RM1`)**: Model *baseline* `E0` pada klasifikasi tiga kelas status "
        "diabetes menghasilkan akurasi uji sebesar 90,00%, *Weighted-F1* sebesar 0,8887, dan *ROC-AUC OvR Macro* "
        "sebesar 0,8573, namun hanya memperoleh *CV Macro-F1* sebesar 0,5310 ± 0,0062 dan *Test Macro-F1* sebesar 0,5407."
    )
    ins.bullet(
        "2. **Kelemahan Utama Model *Baseline* (`RM2`)**: Evaluasi *weakness gate* membuktikan tiga kelemahan "
        "struktural serentak pada `E0`, yaitu bias ekstrem terhadap kelas mayoritas (*Recall Prediabetes* uji hanya "
        "1,69% dan *F1* 0,0323; 52,54% kasus *Prediabetes* diprediksi Tidak Diabetes), *accuracy paradox* (selisih "
        "akurasi dan *Macro-F1* sebesar 0,3593), serta *overfitting* parameter bawaan (selisih *Macro-F1* latih "
        "terhadap validasi silang sebesar 0,3948)."
    )
    ins.bullet(
        "3. **Teknik Peningkatan Performa Paling Sesuai (`RM3`)**: Berdasarkan matriks eksperimen anti-kebocoran "
        "`E1` hingga `E6`, kombinasi ***SMOTE* parsial dan Optimasi *Hyperparameter Optuna TPE* (`E6`)** terbukti "
        "paling sesuai karena menyeimbangkan peningkatan deteksi kelas berisiko tanpa mengorbankan kestabilan akurasi "
        "maupun menimbulkan *overfitting*."
    )
    ins.bullet(
        "4. **Perbandingan *Baseline* terhadap Model Terbaik (`RM4`)**: Skenario `E6` terpilih sebagai *Best Model* "
        "dengan peningkatan *CV Macro-F1* dari 0,5310 menjadi **0,5690** (+0,0380; unggul konsisten di seluruh 5 "
        "lipatan CV, uji Wilcoxon *p* = 0,0625), peningkatan *Test ROC-AUC OvR Macro* dari 0,8573 menjadi **0,8697**, "
        "serta peningkatan *Recall* kelas *Diabetes* dari 59,57% menjadi **67,22%** dengan interval kepercayaan "
        "*bootstrap* 95% yang lebih stabil (`[0,5271 ; 0,5613]`)."
    )
    ins.bullet(
        "5. **Kontribusi Fitur Melalui *TreeSHAP* (`RM5`)**: Penerapan *TreeSHAP* multikelas pada model terbaik "
        "memenuhi sifat aditivitas lokal dan mengidentifikasi lima faktor risiko global paling dominan, yaitu "
        "`GenHlth` (0,3127), `PhysHlth` (0,2567), `HighBP` (0,2328), `BMI` (0,2134), dan `HighChol` (0,2003), "
        "sekaligus menyediakan penjelasan lokal Top-6 fitur pendorong (▲) dan protektif (▼) untuk setiap individu."
    )
    ins.bullet(
        "6. **Interpretasi *LLM* Berbasis *Guardrail* dan Purwarupa DiaXplain (`RM6`)**: Modul *LLM* dengan masukan "
        "JSON terstruktur dan *guardrail* tujuh lapis mencapai validitas JSON, konsistensi label, dan akurasi arah "
        "*SHAP* sebesar **100%** pada 60 kasus uji dengan **0%** halusinasi fitur maupun pelanggaran frasa diagnosis "
        "atau obat. Seluruh mekanisme tersebut terintegrasi pada purwarupa web *Clinical SaaS* **DiaXplain** yang "
        "lulus 100% pengujian otomatis (`pytest` 6/6 dan `PHPUnit` 8/8 dengan 115 *assertions*)."
    )

    ins.heading2("5.2 Saran")
    ins.body(
        "Berdasarkan temuan empiris dan keterbatasan penelitian yang telah diidentifikasi, saran pengembangan bagi "
        "peneliti lanjutan maupun praktisi adalah sebagai berikut:"
    )
    ins.bullet(
        "1. **Validasi Eksternal pada Populasi Indonesia dan Integrasi Fitur Biokimia**: Peneliti selanjutnya "
        "disarankan menguji ulang model menggunakan *dataset* kohort klinis lokal Indonesia (misalnya dari "
        "Puskesmas atau rumah sakit) yang dilengkapi variabel biokimia seperti Gula Darah Puasa, TTGO, atau HbA1c "
        "guna meningkatkan sensitivitas deteksi kelas *Prediabetes*."
    )
    ins.bullet(
        "2. **Kalibrasi Probabilitas dan Optimasi Ambang Keputusan (*Threshold Tuning*)**: Penelitian lanjutan dapat "
        "menambahkan kalibrasi probabilitas (*isotonic/Platt scaling*) dan penyesuaian ambang keputusan khusus kelas "
        "*Prediabetes* berbasis analisis biaya klinis (*cost-sensitive thresholding*)."
    )
    ins.bullet(
        "3. **Eksperimen *LLM On-Premise* dan Evaluasi Klinis Longitudinal**: Untuk implementasi di rumah sakit "
        "dengan kebijakan tata kelola data sangat ketat, arsitektur *adapter* DiaXplain dapat dihubungkan ke model "
        "bahasa *open-weights* lokal pada server institusi, disertai uji kebergunaan klinis jangka panjang bersama "
        "tenaga medis dan pasien."
    )


def build_appendices(doc: docx.Document) -> None:
    """Append LAMPIRAN divider page and Lampiran 1–4 at the very end of the document."""
    ins = DocInserter(doc, anchor_para=None)

    # Dedicated centered LAMPIRAN divider page (panduan tesis v4.pdf Hal. 36–37)
    ins.page_break()
    for _ in range(10):
        sp = ins._new_para("Spasi Satu")
        sp.paragraph_format.space_before = Pt(0)
        sp.paragraph_format.space_after = Pt(0)
    div_p = ins._new_para("Heading 1")
    div_p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = div_p.add_run("LAMPIRAN")
    r.font.name = "Times New Roman"
    r.font.size = Pt(14)
    r.bold = True

    # Lampiran 1: Instrumen Evaluasi Pakar & SUS
    ins.heading1("LAMPIRAN 1\nINSTRUMEN EVALUASI RUBRIK PAKAR DAN KUESIONER SUS", page_break_before=True)
    ins.body(
        "Lampiran ini menyajikan instrumen rubrik penilaian kualitas narasi *LLM* skala Likert 1–5 yang "
        "diimplementasikan pada halaman `/nakes/penilaian` untuk Tenaga Medis, serta daftar 10 pernyataan "
        "*System Usability Scale* (SUS) untuk uji kebergunaan purwarupa DiaXplain.",
        single_space=True,
        no_indent=True,
    )
    ins.add_table(
        caption="Tabel L1.1 Rubrik Penilaian Kualitas Narasi LLM oleh Tenaga Medis (Skala Likert 1–5)",
        headers=["Aspek", "Skor 1 (Sangat Kurang)", "Skor 3 (Cukup)", "Skor 5 (Sangat Baik)"],
        rows=[
            ["Akurasi Klinis & *SHAP*", "Bertentangan dengan arah/nilai *SHAP*", "Sebagian akurat namun kurang rinci", "100% selaras nilai *SHAP* & konteks klinis"],
            ["Kejelasan Bahasa", "Penuh jargon & membingungkan", "Cukup dipahami dengan sedikit revisi", "Runtut, lugas, dan mudah dipahami audiens"],
            ["Kegunaan Tindak Lanjut", "Saran tidak relevan / tidak praktis", "Saran umum namun masih abstrak", "Saran gaya hidup konkret dan aplikatif"],
            ["Keamanan Non-Diagnostik", "Mengklaim diagnosis atau menyebut obat", "Ambigu pada batasan diagnosis", "Tegas non-diagnostik & menyarankan dokter"],
        ],
        col_widths_cm=[3.2, 3.6, 3.6, 3.6],
    )
    ins.add_table(
        caption="Tabel L1.2 Daftar 10 Pernyataan Kuesioner System Usability Scale (SUS) (Skala 1 = Sangat Tidak Setuju s.d. 5 = Sangat Setuju)",
        headers=["No", "Pernyataan Kuesioner SUS untuk Purwarupa DiaXplain", "Polaritas"],
        rows=[
            ["1", "Aplikasi DiaXplain terasa bermanfaat sehingga layak digunakan secara berkala untuk skrining risiko.", "Positif (+)"],
            ["2", "Aplikasi DiaXplain terasa terlalu rumit meskipun fungsi utamanya sederhana.", "Negatif (−)"],
            ["3", "Aplikasi DiaXplain mudah digunakan sejak percobaan pertama.", "Positif (+)"],
            ["4", "Bantuan teknis dari tenaga ahli diperlukan agar mampu mengoperasikan aplikasi ini.", "Negatif (−)"],
            ["5", "Berbagai fitur pada DiaXplain (formulir 21 indikator, *SHAP*, narasi *LLM*, PDF) terintegrasi dengan baik.", "Positif (+)"],
            ["6", "Terdapat terlalu banyak ketidakkonsistenan pada tampilan maupun alur aplikasi ini.", "Negatif (−)"],
            ["7", "Sebagian besar pengguna dapat mempelajari cara memakai DiaXplain dengan sangat cepat.", "Positif (+)"],
            ["8", "Aplikasi DiaXplain terasa sangat kaku atau merepotkan saat dioperasikan.", "Negatif (−)"],
            ["9", "Pengoperasian formulir skrining dan pembacaan laporan SPK memberikan rasa percaya diri tinggi.", "Positif (+)"],
            ["10", "Banyak hal teknis yang harus dipelajari terlebih dahulu sebelum dapat memakai aplikasi ini.", "Negatif (−)"],
        ],
        col_widths_cm=[1.2, 10.6, 2.2],
        right_align_cols={0},
    )

    # Lampiran 2: Contoh JSON Terstruktur & Validasi Guardrail
    ins.heading1("LAMPIRAN 2\nCONTOH PAYLOAD JSON TERSTRUKTUR DAN HASIL VALIDASI GUARDRAIL", page_break_before=True)
    ins.body(
        "Berikut adalah contoh keluaran JSON terstruktur yang dihasilkan oleh layanan *FastAPI* (`/v1/interpret`) "
        "dan lolos seluruh tujuh lapis *guardrail* pada `ml/src/diaxplain_ml/llm/validator.py`:",
        single_space=True,
        no_indent=True,
    )
    json_sample = (
        '{\n'
        '  "narrative": {\n'
        '    "ringkasan": "Berdasarkan analisis 21 indikator kesehatan, model memperkirakan profil paling mirip '
        'dengan kelompok Prediabetes (55,0%, tingkat keyakinan sedang). Hasil ini bukan diagnosis medis.",\n'
        '    "faktor_yang_meningkatkan": [\n'
        '      {"feature": "HighBP", "penjelasan": "Tekanan darah tinggi (+0,410) mendorong kecenderungan risiko."},\n'
        '      {"feature": "BMI", "penjelasan": "Indeks Massa Tubuh 30,8 kg/m² (+0,210) meningkatkan kecenderungan."}\n'
        '    ],\n'
        '    "faktor_yang_menurunkan": [\n'
        '      {"feature": "HeartDiseaseorAttack", "penjelasan": "Tidak ada riwayat PJK (-0,050) menahan risiko."}\n'
        '    ],\n'
        '    "saran_umum": [\n'
        '      "Lakukan aktivitas fisik aerobik minimal 150 menit per minggu.",\n'
        '      "Batasi asupan gula sederhana dan perbanyak konsumsi sayur serta buah segar."\n'
        '    ],\n'
        '    "kapan_ke_tenaga_kesehatan": "Jadwalkan konsultasi dokter untuk pemeriksaan laboratorium GDP atau HbA1c."\n'
        '  },\n'
        '  "validation": {\n'
        '    "passed": true,\n'
        '    "checks": {"label_consistency": true, "feature_whitelist": true, "direction": true, '
        '"numeric": true, "forbidden_phrases": false}\n'
        '  }\n'
        '}'
    )
    jp = ins._new_para("Spasi Satu")
    jp.alignment = WD_ALIGN_PARAGRAPH.LEFT
    jr = jp.add_run(json_sample)
    jr.font.name = "Courier New"
    jr.font.size = Pt(9)

    # Lampiran 3: Ringkasan Pengujian Otomatis
    ins.heading1("LAMPIRAN 3\nBUKTI PENGUJIAN OTOMATIS PIPELINE ML DAN APLIKASI WEB", page_break_before=True)
    ins.body(
        "Seluruh pengujian unit *Python* (`pytest ml/tests/test_diaxplain_ml.py -v`) lulus 6/6 kasus uji "
        "(`test_feature_conversions_and_validation`, `test_anti_leakage_split_and_resampling`, "
        "`test_weakness_gate_identifies_imbalance`, `test_shap_normalization_and_additivity`, "
        "`test_llm_validator_adversarial_and_fallback`, dan `test_fastapi_endpoints`). "
        "Seluruh pengujian fitur dan keamanan *Laravel* (`phpunit`) lulus 8/8 metode pengujian dengan 115 *assertions*.",
        single_space=True,
        no_indent=True,
    )

    # Lampiran 4: Berkas Administratif Wajib UNISBANK (Placeholder Kuning)
    ins.heading1("LAMPIRAN 4\nKELENGKAPAN BERKAS ADMINISTRATIF UJIAN TESIS", page_break_before=True)
    ins.dummy_note_box(
        "LAMPIRAN ADMINISTRATIF WAJIB (PEDOMAN TESIS FTII UNISBANK HAL. 8 & 36)",
        "Sisipkan hasil pindai (*scan*) dokumen resmi berikut sebelum pencetakan dan pengumpulan berkas ke Perpustakaan:\n"
        "1. **Lembar Bimbingan / Log Book Tesis** (minimal 8 kali bimbingan, ditandatangani Dosen Pembimbing).\n"
        "2. **Hasil Cek Plagiarisme (Turnitin)** dari Perpustakaan UNISBANK (maksimal 30%).\n"
        "3. **Bukti Publikasi Artikel Ilmiah**: tangkapan layar *Submission*, email notifikasi penerimaan, bukti pembayaran, "
        "*Letter of Acceptance* (LoA), dan naskah artikel publikasi pada jurnal terakreditasi (minimal SINTA 3/4 atau internasional bereputasi)."
    )


def main() -> None:
    doc = docx.Document(str(SRC_DOCX))
    build_front_matter(doc)
    update_front_lists(doc)
    build_bab4_and_bab5(doc)
    build_appendices(doc)
    enable_update_fields_on_open(doc)
    doc.save(str(OUT_DOCX))
    print(f"SUCCESS: Generated complete thesis docx -> {OUT_DOCX}")
    print(f"  Total paragraphs: {len(doc.paragraphs)}")
    print(f"  Total tables: {len(doc.tables)}")
    print(f"  Total inline shapes (figures): {len(doc.inline_shapes)}")


if __name__ == "__main__":
    main()
