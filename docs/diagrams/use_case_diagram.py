"""
TrustBridge use case diagram (UML), drawn as SVG with plain Python (no libraries needed).

    python3 docs/diagrams/use_case_diagram.py
      -> docs/diagrams/use-case-diagram.svg   (open in a browser, or insert in Word)
      -> docs/diagrams/use-case-diagram.png   (if Google Chrome is installed, for the report)

Edit USE_CASES / LINKS below when a feature changes, then run it again.
Notation: stick figure = actor, oval = use case, box = TrustBridge system, line = actor takes part,
hollow-triangle arrow = generalisation (Buyer and Seller are both a User; Super admin can do what Reviewer
and Finance can do).
"""

import os
import shutil
import subprocess
from html import escape

HERE = os.path.dirname(os.path.abspath(__file__))
W, H = 2140, 1680

# ---------------- Use cases: id, text, column x, row y ----------------
# Column A/B = what buyers and sellers do, column C = what staff do; packages group them.
A, B, C = 560, 930, 1420
PACKAGES = [
    # title, x, y, width, height
    ("Account and identity", A - 190, 110, 380, 395),
    ("Deals and payment", A - 190, 525, 380, 630),
    ("Disputes", B - 175, 110, 350, 585),
    ("Trust and communication", B - 175, 715, 350, 525),
    ("Verification and moderation", C - 205, 110, 410, 330),
    ("Money and disputes", C - 205, 460, 410, 410),
    ("Super admin only", C - 205, 890, 410, 410),
    ("Automatic (by the system)", A - 190, 1175, 735, 165),
]

USE_CASES = {
    # Account and identity (every user)
    "UC01": ("Register / log in\n(email or Google)", A, 170),
    "UC02": ("Reset forgotten password", A, 245),
    "UC03": ("Manage profile\n(+60 phone, photo, password)", A, 320),
    "UC04": ("Detect GPS location\n(town and state only)", A, 395),
    "UC05": ("Verify identity (IC photos,\nIC number check, face video)", A, 465),
    # Deals and payment
    "UC06": ("Create deal\n(as buyer or seller)", A, 590),
    "UC07": ("Join deal\n(code or QR)", A, 660),
    "UC08": ("Cancel deal\n(before payment)", A, 730),
    "UC09": ("Track deal and\nnotifications", A, 800),
    "UC10": ("Pay into escrow\n(Stripe Checkout)", A, 870),
    "UC11": ("Confirm item received", A, 940),
    "UC12": ("Save payout bank account", A, 1010),
    "UC13": ("Mark as shipped\n(tracking, serial no. / IMEI)", A, 1085),
    # Disputes
    "UC14": ("Raise dispute\n(reason, evidence)", B, 170),
    "UC15": ("Respond to dispute", B, 240),
    "UC16": ("Answer admin's request\nfor more evidence", B, 310),
    "UC17": ("Propose / accept\nan agreement", B, 385),
    "UC18": ("Upload police report\nand result", B, 460),
    "UC19": ("Send item back\n(refund after return)", B, 535),
    "UC20": ("Check returned item /\nreport a problem", B, 615),
    # Trust and communication
    "UC21": ("Chat with the\nother party", B, 780),
    "UC22": ("Rate the other party", B, 850),
    "UC23": ("Report a user", B, 915),
    "UC24": ("View trust profile", B, 980),
    "UC25": ("Request the other\nparty's details", B, 1050),
    "UC26": ("Download receipt /\npolice report pack", B, 1125),
    # Verification and moderation (reviewer)
    "UC27": ("Review identity verification\n(approve / reject)", C, 170),
    "UC28": ("Resolve user reports", C, 240),
    "UC29": ("Flag / suspend user", C, 305),
    "UC30": ("Release contact details\n(stage 1: name + phone)", C, 380),
    # Money and disputes (finance)
    "UC31": ("Monitor transactions\nand where the money is", C, 520),
    "UC32": ("Decide dispute: refund, release\nor refund after return", C, 595),
    "UC33": ("Ask for more evidence", C, 665),
    "UC34": ("Hold for police report", C, 730),
    "UC35": ("Record seller payout\n(bank transfer)", C, 805),
    # Super admin only
    "UC36": ("Release IC details\n(stage 2, with police report)", C, 950),
    "UC37": ("Record authority request\nand export disclosure", C, 1025),
    "UC38": ("Delete / anonymise user", C, 1095),
    "UC39": ("Manage staff roles", C, 1160),
    "UC40": ("View IC access log", C, 1230),
    # Automatic
    "UC41": ("Confirm payment and refunds\n(signed webhook)", A + 120, 1255),
    "UC42": ("Auto-refund, auto-release\nand reminders", B + 70, 1255),
}

# ---------------- Actors: name, x, y (feet position) ----------------
ACTORS = {
    "Google": (150, 210),
    "User": (285, 760),
    "Buyer": (110, 600),
    "Seller": (110, 1000),
    "Reviewer": (1880, 290),
    "Finance": (1880, 700),
    "Super admin": (2030, 1110),
    "Stripe": (290, 1500),
    "Scheduler": (1010, 1520),
}
GENERALISATIONS = [("Buyer", "User"), ("Seller", "User"), ("Super admin", "Reviewer"), ("Super admin", "Finance")]

LINKS = {
    "Google": ["UC01"],
    "User": ["UC01", "UC02", "UC03", "UC04", "UC05", "UC06", "UC07", "UC08", "UC09",
             "UC16", "UC17", "UC18", "UC21", "UC22", "UC23", "UC24", "UC25", "UC26"],
    "Buyer": ["UC10", "UC11", "UC14", "UC19"],
    "Seller": ["UC12", "UC13", "UC15", "UC20"],
    "Reviewer": ["UC27", "UC28", "UC29", "UC30", "UC31"],
    "Finance": ["UC31", "UC32", "UC33", "UC34", "UC35"],
    "Super admin": ["UC36", "UC37", "UC38", "UC39", "UC40"],
    "Stripe": ["UC10", "UC41"],
    "Scheduler": ["UC42"],
}

RX, RY = 150, 31  # use case oval size
INK, LINE, BOX, PAPER = "#0B1F4B", "#94A3B8", "#475569", "#FFFFFF"


def actor_svg(name, x, y):
    head = y - 78
    return f"""<g>
  <circle cx="{x}" cy="{head}" r="13" fill="{PAPER}" stroke="{INK}" stroke-width="2"/>
  <line x1="{x}" y1="{head + 13}" x2="{x}" y2="{y - 25}" stroke="{INK}" stroke-width="2"/>
  <line x1="{x - 20}" y1="{y - 48}" x2="{x + 20}" y2="{y - 48}" stroke="{INK}" stroke-width="2"/>
  <line x1="{x}" y1="{y - 25}" x2="{x - 16}" y2="{y}" stroke="{INK}" stroke-width="2"/>
  <line x1="{x}" y1="{y - 25}" x2="{x + 16}" y2="{y}" stroke="{INK}" stroke-width="2"/>
  <text x="{x}" y="{y + 22}" text-anchor="middle" font-size="17" font-weight="600" fill="{INK}">{escape(name)}</text>
</g>"""


def anchor(name):
    """Where lines meet an actor: the middle of the body."""
    x, y = ACTORS[name]
    return x, y - 45


def edge_point(cx, cy, tx, ty):
    """Point on the oval's border in the direction of (tx, ty), so lines stop at the oval."""
    dx, dy = tx - cx, ty - cy
    if dx == 0 and dy == 0:
        return cx, cy
    k = 1 / ((dx / RX) ** 2 + (dy / RY) ** 2) ** 0.5
    return cx + dx * k, cy + dy * k


def build():
    out = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}" '
           f'font-family="IBM Plex Sans, Helvetica, Arial, sans-serif">',
           f'<rect width="{W}" height="{H}" fill="{PAPER}"/>',
           '<defs><marker id="gen" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="14" markerHeight="14" orient="auto">'
           f'<path d="M0,0 L12,6 L0,12 Z" fill="{PAPER}" stroke="{INK}" stroke-width="1.2"/></marker></defs>']

    # System boundary and title
    out.append(f'<rect x="{A - 230}" y="40" width="{C + 245 - (A - 230)}" height="1330" rx="14" fill="none" stroke="{INK}" stroke-width="2.5"/>')
    out.append(f'<text x="{(A - 230 + C + 245) / 2}" y="78" text-anchor="middle" font-size="26" font-weight="700" fill="{INK}">'
               'TrustBridge (Android app + admin web)</text>')

    for title, x, y, w, h in PACKAGES:
        out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="10" fill="#F8FAFC" stroke="#CBD5E1" stroke-width="1.5" stroke-dasharray="6 4"/>')
        out.append(f'<text x="{x + 14}" y="{y + 24}" font-size="15" font-weight="700" fill="{BOX}">{escape(title)}</text>')

    # Lines first, so the ovals are drawn on top of them
    for actor, ucs in LINKS.items():
        ax, ay = anchor(actor)
        for uc in ucs:
            _, cx, cy = USE_CASES[uc]
            ex, ey = edge_point(cx, cy, ax, ay)
            out.append(f'<line x1="{ax}" y1="{ay}" x2="{ex:.1f}" y2="{ey:.1f}" stroke="{LINE}" stroke-width="1.3"/>')
    for child, parent in GENERALISATIONS:
        cx, cy = anchor(child)
        px, feet = ACTORS[parent]
        # arrow head just under the parent's name (child below) or just above its head (child above)
        tx, ty = (px, feet + 34) if cy > feet else (px, feet - 98)
        out.append(f'<line x1="{cx}" y1="{cy}" x2="{tx:.1f}" y2="{ty:.1f}" stroke="{INK}" stroke-width="1.8" marker-end="url(#gen)"/>')

    for uc, (text, x, y) in USE_CASES.items():
        out.append(f'<ellipse cx="{x}" cy="{y}" rx="{RX}" ry="{RY}" fill="{PAPER}" stroke="{INK}" stroke-width="1.6"/>')
        lines = text.split("\n")
        first = y - (len(lines) - 1) * 8 + 5
        for i, line in enumerate(lines):
            out.append(f'<text x="{x}" y="{first + i * 16}" text-anchor="middle" font-size="13.5" fill="{INK}">{escape(line)}</text>')
        # UC number just left of the oval (the table in DESIGN.md section 2 uses the same numbers)
        out.append(f'<text x="{x - RX - 6}" y="{y + 4}" text-anchor="end" font-size="11" font-weight="700" fill="{BOX}" '
                   f'stroke="{PAPER}" stroke-width="3" paint-order="stroke">{uc}</text>')

    for name, (x, y) in ACTORS.items():
        out.append(actor_svg(name, x, y))

    out.append(f'<text x="40" y="{H - 30}" font-size="14" fill="{BOX}">Buyer and Seller are roles per deal: one account can be the buyer in one deal and the seller in another. '
               'Super admin can also do everything Reviewer and Finance can do.</text>')
    out.append("</svg>")
    return "\n".join(out)


def main():
    svg_path = os.path.join(HERE, "use-case-diagram.svg")
    with open(svg_path, "w", encoding="utf-8") as f:
        f.write(build())
    print("wrote", svg_path)

    chrome = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
    if os.path.exists(chrome):
        png_path = os.path.join(HERE, "use-case-diagram.png")
        html = os.path.join(HERE, ".render.html")
        with open(html, "w") as f:
            f.write(f'<html><body style="margin:0"><img src="use-case-diagram.svg" width="{W}" height="{H}"></body></html>')
        subprocess.run([chrome, "--headless", "--disable-gpu", "--hide-scrollbars", f"--window-size={W},{H}",
                        "--force-device-scale-factor=1", f"--screenshot={png_path}", "file://" + html],
                       check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        os.remove(html)
        print("wrote", png_path)


if __name__ == "__main__":
    main()
