"""
TrustBridge overall use-case diagram, clean layout (no crossing lines), drawn as SVG with plain Python.

    python3 docs/diagrams/use_case_overall.py
      -> docs/diagrams/use-case-overall.svg
      -> docs/diagrams/use-case-overall.png   (rendered with Google Chrome, 2x for print)

Layout: every actor stands next to the use cases it takes part in.
  left   User (and Google)           -> Android app, column A (use cases of either party)
  gap    Buyer, Seller               -> Android app, column B (buyer-only / seller-only use cases)
  top    Stripe                      -> UC10 Pay, UC41 webhook, UC42 auto-refund, UC32 refund decision
  bottom Scheduler                   -> UC42
  right  Reviewer, Finance, Admin    -> admin web packages
Generalisations: Buyer and Seller are a User (one tree to User); Admin can do what Reviewer and Finance do.
Same use cases and actors as use_case_diagram.py and the snippets in snippets/.
"""

import os
import subprocess
from html import escape

HERE = os.path.dirname(os.path.abspath(__file__))
W, H = 2680, 1590
BAND_H = 76       # heading band above the drawing
RX, RY = 160, 28
ROW = 62          # vertical space per use case
HEAD = 42         # package title height
PAD = 12          # package bottom padding
GAP = 16          # space between packages
INK, LINE, MUTED, PAPER, PKG, PKG_LINE = "#0B1F4B", "#7C8BA1", "#475569", "#FFFFFF", "#F5F8FC", "#C3CEDD"

UC = {
    "UC01": "Register / log in\n(e-mail or Google)", "UC02": "Reset forgotten password",
    "UC03": "Manage profile\n(phone, photo, password)", "UC04": "Detect GPS location\n(town and state only)",
    "UC05": "Verify identity\n(IC photos, face video)", "UC06": "Create deal\n(as buyer or seller)",
    "UC07": "Join deal (code or QR)", "UC08": "Cancel deal\n(before payment)", "UC09": "Track deal and\nnotifications",
    "UC10": "Pay into escrow\n(Stripe Checkout)", "UC11": "Confirm item received\n(release payment)",
    "UC12": "Save payout\nbank account", "UC13": "Mark as shipped\n(tracking, serial / IMEI)",
    "UC14": "Raise dispute\n(reason, evidence)", "UC15": "Respond to dispute",
    "UC16": "Answer admin's request\nfor more evidence", "UC17": "Propose / accept\nan agreement",
    "UC18": "Upload police report\nand result", "UC19": "Send item back\n(refund after return)",
    "UC20": "Check returned item /\nreport a problem", "UC21": "Chat with the other party",
    "UC22": "Rate the other party", "UC23": "Report a user", "UC24": "View trust profile",
    "UC25": "Request the other\nparty's details", "UC26": "Download receipt /\npolice report pack",
    "UC27": "Review identity\nverification", "UC28": "Resolve user reports", "UC29": "Flag / suspend user",
    "UC30": "Release contact details\n(stage 1)", "UC31": "Monitor transactions\n(where the money is)",
    "UC32": "Decide dispute (refund,\nrelease, return)", "UC33": "Ask for more evidence",
    "UC34": "Hold for police report", "UC35": "Record seller payout\n(bank transfer)",
    "UC36": "Release IC details\n(stage 2, police report)", "UC37": "Record authority request,\nexport disclosure",
    "UC38": "Delete / anonymise user", "UC39": "Manage staff roles", "UC40": "View IC access log",
    "UC41": "Confirm payment\n(signed Stripe webhook)", "UC42": "Auto-refund, auto-release\nand reminders",
}

# ---------------- columns of packages: (x centre, first y or None = centred, [(title, [ucs])])
APP_TOP, APP_BOTTOM = 66, 1478
COL_A = (440, 98, [
    ("Account and identity", ["UC01", "UC02", "UC03", "UC04", "UC05"]),
    ("Deal setup and tracking", ["UC06", "UC07", "UC08", "UC09"]),
    ("Disputes (either party)", ["UC16", "UC17", "UC18"]),
    ("Trust and communication", ["UC21", "UC22", "UC23", "UC24", "UC25", "UC26"]),
])
COL_B = (950, None, [
    ("Buyer: payment and disputes", ["UC10", "UC11", "UC14", "UC19"]),
    ("Seller: payout and shipping", ["UC12", "UC13", "UC15", "UC20"]),
])
COL_C = (2090, None, [
    ("Verification and moderation", ["UC27", "UC28", "UC29", "UC30"]),
    ("Money and disputes", ["UC31", "UC32", "UC33", "UC34", "UC35"]),
    ("Admin only", ["UC36", "UC37", "UC38", "UC39", "UC40"]),
])

POS = {}       # uc -> (x, y)
PACKAGES = []  # (title, x, y, w, h)
PKG_CENTRE = {}


def pack(col):
    x, y0, pkgs = col
    total = sum(HEAD + len(u) * ROW + PAD for _, u in pkgs) + GAP * (len(pkgs) - 1)
    y = y0 if y0 is not None else (APP_TOP + APP_BOTTOM) / 2 - total / 2
    for title, ucs in pkgs:
        h = HEAD + len(ucs) * ROW + PAD
        PACKAGES.append((title, x - RX - 25, y, 2 * RX + 50, h))
        PKG_CENTRE[title] = y + HEAD + len(ucs) * ROW / 2
        for i, uc in enumerate(ucs):
            POS[uc] = (x, y + HEAD + ROW / 2 + i * ROW)
        y += h + GAP


for c in (COL_A, COL_B, COL_C):
    pack(c)
# automatic use cases (backend box in the middle), staggered so Stripe reaches both without crossing
MID_Y = (APP_TOP + APP_BOTTOM) / 2
POS["UC41"] = (1530, MID_Y - 60)
POS["UC42"] = (1695, MID_Y + 70)

# ---------------- actors: name -> (x, y of the body middle)
ACTORS = {
    "User": (115, PKG_CENTRE["Deal setup and tracking"] + 120),
    "Google": (115, POS["UC01"][1] - 10),
    "Buyer": (1240, PKG_CENTRE["Buyer: payment and disputes"]),
    "Seller": (1240, PKG_CENTRE["Seller: payout and shipping"]),
    "Stripe": (1845, 170),
    "Scheduler": (1695, MID_Y + 280),
    "Reviewer": (2490, PKG_CENTRE["Verification and moderation"]),
    "Finance": (2490, PKG_CENTRE["Money and disputes"]),
    "Admin": (2490, PKG_CENTRE["Admin only"]),
}
LINKS = {
    "Google": ["UC01"],
    "User": COL_A[2][0][1] + COL_A[2][1][1] + COL_A[2][2][1] + COL_A[2][3][1],
    "Buyer": ["UC10", "UC11", "UC14", "UC19"],
    "Seller": ["UC12", "UC13", "UC15", "UC20"],
    "Stripe": ["UC10", "UC41", "UC42", "UC32"],
    "Scheduler": ["UC42"],
    "Reviewer": ["UC27", "UC28", "UC29", "UC30", "UC31"],
    "Finance": ["UC31", "UC32", "UC33", "UC34", "UC35"],
    "Admin": ["UC36", "UC37", "UC38", "UC39", "UC40"],
}
assert sorted(POS) == sorted(UC), "every use case must be placed once"


def edge(cx, cy, tx, ty):
    dx, dy = tx - cx, ty - cy
    k = 1 / ((dx / RX) ** 2 + (dy / RY) ** 2) ** 0.5
    return cx + dx * k, cy + dy * k


def actor(name, x, y, label_below=True):
    feet = y + 45
    head = feet - 78
    t = f"""<g stroke="{INK}" stroke-width="2.2" fill="none">
  <circle cx="{x}" cy="{head}" r="13" fill="{PAPER}"/>
  <line x1="{x}" y1="{head + 13}" x2="{x}" y2="{feet - 25}"/><line x1="{x - 21}" y1="{feet - 49}" x2="{x + 21}" y2="{feet - 49}"/>
  <line x1="{x}" y1="{feet - 25}" x2="{x - 17}" y2="{feet}"/><line x1="{x}" y1="{feet - 25}" x2="{x + 17}" y2="{feet}"/></g>"""
    ly = feet + 24 if label_below else head - 40
    t += f'<text x="{x}" y="{ly}" text-anchor="middle" font-size="21" font-weight="700" fill="{INK}" stroke="{PAPER}" stroke-width="5" paint-order="stroke">{escape(name)}</text>'
    if name in ("Google", "Stripe"):
        ey = ly + 18 if label_below else ly + 19
        t += f'<text x="{x}" y="{ey}" text-anchor="middle" font-size="13" font-style="italic" fill="{MUTED}">«external»</text>'
    return t


def line(x1, y1, x2, y2, **kw):
    a = " ".join(f'{k.replace("_", "-")}="{v}"' for k, v in kw.items())
    return f'<line x1="{x1:.1f}" y1="{y1:.1f}" x2="{x2:.1f}" y2="{y2:.1f}" {a}/>'


def build():
    o = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H + BAND_H}" viewBox="0 0 {W} {H + BAND_H}" font-family="Helvetica, Arial, sans-serif">',
         f'<rect width="{W}" height="{H + BAND_H}" fill="{PAPER}"/>',
         f'<rect width="{W}" height="{BAND_H}" fill="{INK}"/>',
         f'<text x="36" y="51" font-size="34" font-weight="700" fill="{PAPER}">TrustBridge – Overall Use-case Diagram</text>',
         f'<text x="{W - 36}" y="50" text-anchor="end" font-size="21" fill="#C9D6EA">9 actors · 42 use cases (UC01 – UC42) · Android app, backend, admin web</text>',
         f'<g transform="translate(0,{BAND_H})">',
         '<defs><marker id="gen" viewBox="0 0 14 14" refX="13" refY="7" markerWidth="18" markerHeight="18" orient="auto" markerUnits="userSpaceOnUse">'
         f'<path d="M0,0 L14,7 L0,14 Z" fill="{PAPER}" stroke="{INK}" stroke-width="1.6"/></marker></defs>',
         ]

    # system boundaries
    def system(x1, x2, y1, y2, title, left=False):
        o.append(f'<rect x="{x1}" y="{y1}" width="{x2 - x1}" height="{y2 - y1}" rx="16" fill="none" stroke="{INK}" stroke-width="2.6"/>')
        tx, anchor = (x1 + 22, "start") if left else ((x1 + x2) / 2, "middle")
        for i, part in enumerate(title.split("\n")):
            o.append(f'<text x="{tx}" y="{y1 + 34 + 26 * i}" text-anchor="{anchor}" font-size="23" font-weight="700" fill="{INK}">{escape(part)}</text>')
    system(240, 1150, APP_TOP - 20, APP_BOTTOM + 22, "TrustBridge Android app")
    mid_top, mid_bot = POS["UC41"][1] - 125, POS["UC42"][1] + 60
    system(1360, 1860, mid_top, mid_bot, "TrustBridge backend\n(automatic)", left=True)
    system(1885, 2300, APP_TOP - 20, APP_BOTTOM + 22, "TrustBridge admin web")

    for title, x, y, w, h in PACKAGES:
        o.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="10" fill="{PKG}" stroke="{PKG_LINE}" stroke-width="1.5" stroke-dasharray="7 5"/>')
        o.append(f'<text x="{x + 14}" y="{y + 26}" font-size="16" font-weight="700" fill="{MUTED}">{escape(title)}</text>')

    # associations (drawn before the ovals)
    for a, ucs in LINKS.items():
        ax, ay = ACTORS[a]
        for uc in ucs:
            cx, cy = POS[uc]
            if abs(ax - cx) > RX + 60:   # actor beside the oval: meet it at the tip facing the actor
                ex, ey = (cx - RX if ax < cx else cx + RX), cy
            else:                        # actor above or below
                ex, ey = edge(cx, cy, ax, ay)
            o.append(line(ax, ay, ex, ey, stroke=LINE, stroke_width="1.6"))

    # generalisations: Buyer, Seller -> User (one tree under the app box); Admin -> Finance, Admin -> Reviewer
    trunk_x, bottom_y, left_x = 1305, APP_BOTTOM + 62, 30
    ux, uy = ACTORS["User"]
    bx, by = ACTORS["Buyer"]; sx, sy = ACTORS["Seller"]
    path = f"M{bx + 24},{by} H{trunk_x} V{bottom_y} H{left_x} V{uy} H{ux - 26}"
    o.append(f'<path d="{path}" fill="none" stroke="{INK}" stroke-width="2" marker-end="url(#gen)"/>')
    o.append(f'<path d="M{sx + 24},{sy} H{trunk_x}" fill="none" stroke="{INK}" stroke-width="2"/>')
    ax, ay = ACTORS["Admin"]; fx, fy = ACTORS["Finance"]; rx_, ry_ = ACTORS["Reviewer"]
    o.append(f'<path d="M{ax},{ay - 46} V{fy + 92}" fill="none" stroke="{INK}" stroke-width="2" marker-end="url(#gen)"/>')
    o.append(f'<path d="M{ax + 24},{ay} H{ax + 120} V{ry_} H{rx_ + 26}" fill="none" stroke="{INK}" stroke-width="2" marker-end="url(#gen)"/>')

    # use cases
    for uc, (x, y) in POS.items():
        o.append(f'<ellipse cx="{x}" cy="{y}" rx="{RX}" ry="{RY}" fill="{PAPER}" stroke="{INK}" stroke-width="1.8"/>')
        rows = UC[uc].split("\n")
        first = y - (len(rows)) * 8 + 3
        o.append(f'<text x="{x}" y="{first}" text-anchor="middle" font-size="13" font-weight="700" fill="{MUTED}">{uc}</text>')
        for i, r in enumerate(rows):
            o.append(f'<text x="{x}" y="{first + 16.5 * (i + 1)}" text-anchor="middle" font-size="16.5" fill="{INK}">{escape(r)}</text>')

    for name, (x, y) in ACTORS.items():
        o.append(actor(name, x, y, label_below=name != "Stripe"))

    o.append(f'<text x="{left_x}" y="{H - 14}" font-size="17" fill="{MUTED}">Buyer and Seller are roles per deal: '
             'one account is the buyer in one deal and the seller in another, so both specialise User. '
             'Admin specialises Reviewer and Finance and can do all their use cases.</text>')
    o.append("</g></svg>")
    return "\n".join(o)


def main():
    svg = os.path.join(HERE, "use-case-overall.svg")
    with open(svg, "w", encoding="utf-8") as f:
        f.write(build())
    print("wrote", svg)
    chrome = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
    if os.path.exists(chrome):
        png = os.path.join(HERE, "use-case-overall.png")
        html = os.path.join(HERE, ".render-overall.html")
        with open(html, "w") as f:
            f.write(f'<html><body style="margin:0"><img src="use-case-overall.svg" width="{W}" height="{H + BAND_H}"></body></html>')
        subprocess.run([chrome, "--headless", "--disable-gpu", "--hide-scrollbars", f"--window-size={W},{H + BAND_H}",
                        "--force-device-scale-factor=2", f"--screenshot={png}", "file://" + html],
                       check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        os.remove(html)
        print("wrote", png)


if __name__ == "__main__":
    main()
