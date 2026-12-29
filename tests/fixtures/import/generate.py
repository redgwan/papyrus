#!/usr/bin/env python3
"""Makes the PDFs of this folder. Needs pikepdf and qpdf; run it from anywhere."""
import base64
import os
import subprocess
import zlib

import pikepdf
from pikepdf import Array, Dictionary, Name, String

HERE = os.path.dirname(os.path.abspath(__file__))


def path(name):
    return os.path.join(HERE, name)


def font(pdf):
    return pdf.make_indirect(Dictionary(Type=Name.Font, Subtype=Name.Type1, BaseFont=Name.Helvetica))


def text(line, x=20, y=None, height=200, size=14):
    return b"BT /F1 %d Tf %d %d Td (%s) Tj ET\n" % (size, x, height - 30 if y is None else y, line.encode())


def add_page(pdf, f, content, width=300, height=200):
    pdf.add_blank_page(page_size=(width, height))
    page = pdf.pages[-1]
    page.Resources = Dictionary(Font=Dictionary(F1=f))
    page.Contents = pdf.make_stream(content)
    return page


def save(pdf, name, **options):
    options.setdefault("object_stream_mode", pikepdf.ObjectStreamMode.disable)
    pdf.save(path(name), static_id=True, **options)


def classic():
    """Three pages with links of every kind and everything that must not be copied."""
    pdf = pikepdf.new()
    f = font(pdf)
    for n in range(1, 4):
        add_page(pdf, f, text(f"Fixture page {n}"))
    p1, p2, p3 = (p.obj for p in pdf.pages)

    def link(y, **entries):
        return pdf.make_indirect(Dictionary(Type=Name.Annot, Subtype=Name.Link, Rect=[20, y, 200, y + 15],
                                            Border=[0, 0, 0], **entries))

    script = Dictionary(S=Name.JavaScript, JS=String("app.alert('evil')"))
    p1.Annots = Array([
        link(120, A=Dictionary(S=Name.URI, URI=String("https://example.org/a b"))),
        link(100, Dest=Array([p2, Name.XYZ, 0, 200, 0])),
        link(80, A=Dictionary(S=Name.GoTo, D=String("third"))),
        link(60, A=Dictionary(S=Name.Launch, F=String("evil.exe"))),
        link(40, A=script),
        link(20, A=Dictionary(S=Name.URI, URI=String("javascript:alert(1)"))),
        pdf.make_indirect(Dictionary(Type=Name.Annot, Subtype=Name.Widget, FT=Name.Tx, T=String("field"),
                                     Rect=[200, 20, 280, 40])),
    ])
    p1.AA = Dictionary(O=script)
    attached = pdf.make_stream(b"secret attachment", Type=Name.EmbeddedFile)
    spec = pdf.make_indirect(Dictionary(Type=Name.Filespec, F=String("a.txt"), EF=Dictionary(F=attached)))
    pdf.Root.Names = Dictionary(
        Dests=Dictionary(Names=Array([String("third"), Array([p3, Name.Fit])])),
        EmbeddedFiles=Dictionary(Names=Array([String("a.txt"), spec])),
        JavaScript=Dictionary(Names=Array([String("s"), script])),
    )
    pdf.Root.OpenAction = script
    pdf.Root.AcroForm = Dictionary(Fields=Array([p1.Annots[6]]))
    outline = pdf.make_indirect(Dictionary(Title=String("One"), Dest=Array([p1, Name.Fit])))
    pdf.Root.Outlines = pdf.make_indirect(Dictionary(Type=Name.Outlines, First=outline, Last=outline, Count=1))
    outline.Parent = pdf.Root.Outlines
    # Active content hidden among the resources of a page.
    # Names in a comment count as used, which keeps the entries in play.
    used = b"q Q % /A /B /C"
    hidden = pdf.make_stream(used, Type=Name.XObject, Subtype=Name.Form, BBox=[0, 0, 1, 1])
    hidden.AA = Dictionary(O=script)
    hidden.Resources = Dictionary(Properties=Dictionary(A=script, B=spec, C=p3))
    p2.Resources.XObject = Dictionary(Hidden=hidden)
    p2.Contents = pdf.make_stream(p2.Contents.read_bytes() + b"/Hidden Do\n")
    save(pdf, "classic.pdf", compress_streams=False)


def variants():
    def qpdf(name, *options):
        subprocess.run(["qpdf", "--static-id", *options, path("classic.pdf"), path(name)], check=True)

    qpdf("compressed.pdf", "--object-streams=generate", "--compress-streams=y")
    qpdf("linearized.pdf", "--linearize")
    subprocess.run(["qpdf", "--static-id", "--static-aes-iv", "--encrypt", "", "owner", "256", "--",
                    path("classic.pdf"), path("encrypted.pdf")], check=True)


def inherited():
    """Page attributes on the nodes of a two-level tree, rotated and cropped pages."""
    pdf = pikepdf.new()
    f = font(pdf)
    leaves = []
    for n, rotate in enumerate((0, 90, 180, 270), 1):
        content = text(f"Turned {rotate}", x=40, y=140) + b"0 0 1 rg 30 30 40 20 re f\n"
        leaf = Dictionary(Type=Name.Page, Contents=pdf.make_stream(content))
        if rotate:
            leaf.Rotate = rotate
        leaves.append(pdf.make_indirect(leaf))
    root = pdf.Root.Pages
    middle = pdf.make_indirect(Dictionary(Type=Name.Pages, Parent=root, Kids=Array(leaves), Count=4,
                                          CropBox=[20, 20, 280, 180]))
    for leaf in leaves:
        leaf.Parent = middle
    root.Kids = Array([middle])
    root.Count = 4
    root.MediaBox = Array([0, 0, 300, 200])
    root.Resources = Dictionary(Font=Dictionary(F1=f))
    save(pdf, "inherited.pdf")


def letterhead():
    pdf = pikepdf.new()
    f = font(pdf)
    add_page(pdf, f, b"0.1 0.3 0.6 rg 0 780 595 62 re f 1 1 1 rg\n" + text("ACME first letterhead", 40, 800, size=20), 595, 842)
    add_page(pdf, f, b"0.6 0.2 0.1 rg 0 0 595 30 re f 1 1 1 rg\n" + text("ACME following page", 40, 10, size=12), 595, 842)
    save(pdf, "letterhead.pdf")


class Raw:
    """A PDF written by hand, for what the tools do not make."""

    def __init__(self):
        self.data = bytearray(b"%PDF-1.5\n")
        self.offsets = {}

    def obj(self, number, body, stream=None, length=None):
        self.offsets[number] = len(self.data)
        if stream is not None:
            body = b"<< %s /Length %d >>\nstream\n%s\nendstream" % (body, len(stream) if length is None else length, stream)
        self.data += b"%d 0 obj\n%s\nendobj\n" % (number, body)

    def table(self, numbers, trailer, free=()):
        at = len(self.data)
        self.data += b"xref\n"
        if 1 in numbers:
            self.data += b"0 1\n0000000000 65535 f \n"
        for number in numbers:
            if number in free:
                self.data += b"%d 1\n0000000000 65535 f \n" % number
            else:
                self.data += b"%d 1\n%010d 00000 n \n" % (number, self.offsets[number])
        self.data += b"trailer\n<< %s >>\nstartxref\n%d\n%%%%EOF\n" % (trailer, at)
        return at

    def write(self, name):
        with open(path(name), "wb") as out:
            out.write(self.data)


FONT = b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>"


def base(raw, contents, pages=b"[3 0 R]", count=1):
    raw.obj(1, b"<< /Type /Catalog /Pages 2 0 R >>")
    raw.obj(2, b"<< /Type /Pages /Kids %s /Count %d >>" % (pages, count))
    raw.obj(3, b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents %s /Resources << /Font << /F1 4 0 R >> >> >>" % contents)


def hybrid():
    """
    As Word writes it: the font is in an object stream and free in the table. An empty
    update section points to the table and, through /XRefStm, to where the font is.
    """
    raw = Raw()
    base(raw, b"5 0 R")
    raw.obj(5, b"", stream=text("Hybrid file"))
    head = b"4 0 "
    raw.obj(6, b"/Type /ObjStm /N 1 /First %d" % len(head), stream=head + FONT)
    entries = bytes([2, 0, 6, 0])
    raw.obj(7, b"/Type /XRef /Size 8 /W [1 2 1] /Index [4 1] /Root 1 0 R", stream=entries)
    first = raw.table([1, 2, 3, 4, 5, 6, 7], b"/Size 8 /Root 1 0 R", free={4})
    at = len(raw.data)
    raw.data += b"xref\n0 0\ntrailer\n<< /Size 8 /Root 1 0 R /Prev %d /XRefStm %d >>\nstartxref\n%d\n%%%%EOF\n" % (first, raw.offsets[7], at)
    raw.write("hybrid.pdf")


def incremental():
    raw = Raw()
    base(raw, b"5 0 R")
    raw.obj(4, FONT)
    raw.obj(5, b"", stream=text("Old revision"))
    first = raw.table([1, 2, 3, 4, 5], b"/Size 6 /Root 1 0 R")
    raw.obj(5, b"", stream=text("New revision"))
    raw.table([5], b"/Size 6 /Root 1 0 R /Prev %d" % first)
    raw.write("incremental.pdf")


def lzw(data):
    codes, table, width, out, bits, count = [256], {bytes([i]): i for i in range(256)}, 9, bytearray(), 0, 0
    word, widths = b"", [9]
    for byte in data:
        longer = word + bytes([byte])
        if longer in table:
            word = longer
            continue
        codes.append(table[word])
        widths.append(width)
        table[longer] = len(table) + 2
        if len(table) + 2 > (1 << width) - 1 and width < 12:
            width += 1
        word = bytes([byte])
    codes += [table[word], 257]
    widths += [width, width]
    for code, size in zip(codes, widths):
        bits, count = (bits << size) | code, count + size
        while count >= 8:
            count -= 8
            out.append((bits >> count) & 0xFF)
    if count:
        out.append((bits << (8 - count)) & 0xFF)
    return bytes(out)


def run_length(data):
    out = bytearray()
    for i in range(0, len(data), 128):
        chunk = data[i:i + 128]
        out.append(len(chunk) - 1)
        out += chunk
    return bytes(out) + b"\x80"


def filters():
    """Every filter, content in several streams, a wrong /Length and junk before the header."""
    raw = Raw()
    base(raw, b"[5 0 R 6 0 R 7 0 R 8 0 R 9 0 R]")
    raw.obj(4, FONT)
    raw.obj(5, b"/Filter [/ASCII85Decode /FlateDecode]",
            stream=base64.a85encode(zlib.compress(text("Ascii85 and flate", y=170))) + b"~>")
    raw.obj(6, b"/Filter /ASCIIHexDecode", stream=text("Hexadecimal", y=145).hex().encode() + b">")
    raw.obj(7, b"/Filter /LZWDecode", stream=lzw(text("Lempel Ziv Welch", y=120)))
    raw.obj(8, b"/Filter /RunLengthDecode", stream=run_length(text("Run length", y=95)))
    raw.obj(9, b"", stream=text("Wrong length", y=70), length=3)
    raw.table([1, 2, 3, 4, 5, 6, 7, 8, 9], b"/Size 10 /Root 1 0 R")
    raw.data = bytearray(b"junk\n") + raw.data
    raw.write("filters.pdf")


classic()
variants()
inherited()
letterhead()
hybrid()
incremental()
filters()
