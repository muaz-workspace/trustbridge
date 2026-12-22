"""
TrustBridge snippet use-case diagrams M1-M9, drawn as SVG with plain Python (same look as use_case_overall.py).

    python3 docs/diagrams/use_case_snippets.py
      -> docs/diagrams/snippets/M*-*.svg
      -> docs/diagrams/snippets/M*-*.png   (rendered with Google Chrome, 2x for print)

Each snippet has a heading band (module number and name), one system boundary, the use cases in one or
two columns, actors on the left or right next to the use cases they take part in, and the
<<extend>> / <<precondition>> relations from the old PlantUML snippets (the .puml files are kept).
"""

import os
import subprocess
from html import escape

HERE = os.path.join(os.path.dirname(os.path.abspath(__file__)), "snippets")
INK, LINE, MUTED, PAPER, BAND, SUB = "#0B1F4B", "#7C8BA1", "#475569", "#FFFFFF", "#0B1F4B", "#C9D6EA"
RX, RY = 178, 40          # use case oval
ROW = 104                 # vertical distance between use cases
COLGAP = 230              # space between two use case columns (tip to tip)
SIDE = 175                # space between system box and actor
BAND_H = 64               # heading band
BOX_PAD_X, BOX_TOP, BOX_BOTTOM = 40, 62, 34

UC = {
    "UC01": "Register / log in\n(e-mail or Google)", "UC02": "Reset forgotten\npassword",
    "UC03": "Manage profile\n(+60 phone, photo, password)", "UC04": "Detect GPS location\n(town and state only)",
    "UC05": "Verify identity\n(IC photos, face video)",
    "UC06": "Create deal\n(as buyer or seller)", "UC07": "Join deal\n(code or QR)",
    "UC08": "Cancel deal\n(before payment)", "UC09": "Track deal and\nnotifications",
    "UC10": "Pay into escrow\n(Stripe Checkout)", "UC11": "Confirm item received\n(release payment)",
    "UC12": "Save payout\nbank account", "UC13": "Mark as shipped\n(tracking, serial no. / IMEI)",
    "UC14": "Raise dispute\n(reason, evidence)", "UC15": "Respond to dispute",
    "UC16": "Answer admin's request\nfor more evidence", "UC17": "Propose / accept\nan agreement",
    "UC18": "Upload police report\nand result", "UC19": "Send item back\n(refund after return)",
    "UC20": "Check returned item /\nreport a problem",
    "UC21": "Chat with the\nother party", "UC22": "Rate the other party", "UC23": "Report a user",
    "UC24": "View trust profile", "UC25": "Request the other\nparty's details",
    "UC26": "Download receipt /\npolice report pack",
    "UC27": "Review identity verification\n(approve / reject)", "UC28": "Resolve user reports",
    "UC29": "Flag / suspend user", "UC30": "Release contact details\n(stage 1: name + phone)",
    "UC31": "Monitor transactions\n(where the money is)", "UC32": "Decide dispute: refund,\nrelease or return",
    "UC33": "Ask for more evidence", "UC34": "Hold for police report",
    "UC35": "Record seller payout\n(bank transfer)",
    "UC36": "Release IC details\n(stage 2, police report)", "UC37": "Record authority request,\nexport disclosure",
    "UC38": "Delete / anonymise user", "UC39": "Manage staff roles", "UC40": "View IC access log",
    "UC41": "Confirm payment and refunds\n(signed Stripe webhook)", "UC42": "Auto-refund, auto-release\nand reminders",
}

# cols: list of columns, each a list of (uc, row). Row may be fractional.
# actors: (name, side, [ucs], note, y_row or None = middle of its use cases, line labels {uc: text})
# rels: (from, to, stereotype, note)  dashed arrow from -> to
# gens: (child, parent)  hollow-triangle arrow; child is drawn under the parent on the same side
SNIPPETS = {
    "M1-account": dict(
        head="M1  Account and Identity", system="TrustBridge Android app", ucs="UC01 – UC05",
        cols=[[("UC01", 0), ("UC02", 1.5), ("UC03", 2.5), ("UC04", 3.5), ("UC05", 4.5)]],
        actors=[("User", "L", ["UC01", "UC02", "UC03", "UC04", "UC05"], "buyer or seller", None, {}),
                ("Google", "R", ["UC01"], "«external»", None, {})],
        rels=[("UC02", "UC01", "«extend»", "forgot password on Login")]),
    "M2-deal-setup": dict(
        head="M2  Deal Setup and Tracking", system="TrustBridge Android app", ucs="UC06 – UC09",
        cols=[[("UC06", 0), ("UC07", 1.5), ("UC08", 2.5), ("UC09", 3.5)]],
        actors=[("User", "L", ["UC06", "UC07", "UC08", "UC09"], "buyer or seller", None, {})],
        rels=[("UC07", "UC06", "«precondition»", "deal code exists")]),
    "M3-payment": dict(
        head="M3  Payment, Shipping and Release", system="TrustBridge Android app", ucs="UC10 – UC13",
        cols=[[("UC10", 0), ("UC11", 1), ("UC12", 2.2), ("UC13", 3.2)]],
        actors=[("Buyer", "L", ["UC10", "UC11"], None, None, {}),
                ("Stripe", "R", ["UC10"], "«external»", None, {}),
                ("Seller", "R", ["UC12", "UC13"], None, None, {})],
        rels=[]),
    "M4-disputes": dict(
        head="M4  Disputes and Returns", system="TrustBridge Android app", ucs="UC14 – UC20",
        cols=[[("UC14", 1.5), ("UC19", 4)],
              [("UC16", 0), ("UC17", 1), ("UC18", 2), ("UC15", 3), ("UC20", 4)]],
        actors=[("Buyer", "L", ["UC14", "UC19"], None, None, {}),
                ("User", "R", ["UC16", "UC17", "UC18"], "buyer or seller", None, {}),
                ("Seller", "R", ["UC15", "UC20"], None, None, {})],
        rels=[("UC16", "UC14", "«extend»", None), ("UC17", "UC14", "«extend»", None),
              ("UC18", "UC14", "«extend»", None), ("UC15", "UC14", "«extend»", None)]),
    "M5-trust": dict(
        head="M5  Trust and Communication", system="TrustBridge Android app", ucs="UC21 – UC26",
        cols=[[("UC21", 0), ("UC22", 1), ("UC23", 2), ("UC24", 3), ("UC25", 4), ("UC26", 5)]],
        actors=[("User", "L", ["UC21", "UC22", "UC23", "UC24", "UC25", "UC26"], "buyer or seller", None, {})],
        rels=[]),
    "M6-automatic": dict(
        head="M6  Automatic Backend Processes", system="TrustBridge backend", ucs="UC41 – UC42",
        cols=[[("UC41", 0), ("UC42", 1.4)]],
        actors=[("Stripe", "L", ["UC41", "UC42"], "«external»", None, {"UC41": "webhook", "UC42": "refund"}),
                ("Scheduler", "R", ["UC42"], "«system», every 15 min", None, {})],
        rels=[]),
    "M7-verification": dict(
        head="M7  Verification and Moderation", system="TrustBridge admin web", ucs="UC27 – UC30",
        cols=[[("UC27", 0), ("UC28", 1), ("UC29", 2.5), ("UC30", 3.5)]],
        actors=[("Reviewer", "L", ["UC27", "UC28", "UC29", "UC30"], None, 1.2, {})],
        gens=[("Admin", "Reviewer")],
        rels=[("UC28", "UC29", "«extend»", "report upheld")]),
    "M8-money": dict(
        head="M8  Money and Disputes", system="TrustBridge admin web", ucs="UC31 – UC35",
        cols=[[("UC31", 0), ("UC33", 1), ("UC34", 2), ("UC35", 3), ("UC32", 4), ("UC29", 5.5)]],
        actors=[("Finance", "L", ["UC31", "UC33", "UC34", "UC35", "UC32"], None, 1.4, {}),
                ("Reviewer", "R", ["UC31"], None, None, {}),
                ("Stripe", "R", ["UC32"], "«external»", None, {"UC32": "refund"})],
        gens=[("Admin", "Finance")],
        rels=[("UC32", "UC29", "«extend»", "party at fault")]),
    "M9-super": dict(
        head="M9  Admin Only", system="TrustBridge admin web", ucs="UC36 – UC40",
        cols=[[("UC30", 0), ("UC36", 1.5), ("UC37", 2.5), ("UC38", 3.5), ("UC39", 4.5), ("UC40", 5.5)]],
        actors=[("Admin", "L", ["UC36", "UC37", "UC38", "UC39", "UC40"], None, None, {})],
        rels=[("UC36", "UC30", "«precondition»", "stage 1 done first")]),
}


def t(x, y, s, size=17, weight="400", fill=INK, anchor="middle", style="", halo=False):
    h = f' stroke="{PAPER}" stroke-width="5" paint-order="stroke"' if halo else ""
    st = f' font-style="{style}"' if style else ""
    return (f'<text x="{x:.1f}" y="{y:.1f}" text-anchor="{anchor}" font-size="{size}" font-weight="{weight}"'
            f' fill="{fill}"{st}{h}>{escape(s)}</text>')


def actor_svg(name, x, y, note):
    feet, head = y + 45, y - 33
    o = (f'<g stroke="{INK}" stroke-width="2.4" fill="none"><circle cx="{x}" cy="{head}" r="14" fill="{PAPER}"/>'
         f'<line x1="{x}" y1="{head + 14}" x2="{x}" y2="{feet - 25}"/><line x1="{x - 23}" y1="{feet - 50}" x2="{x + 23}" y2="{feet - 50}"/>'
         f'<line x1="{x}" y1="{feet - 25}" x2="{x - 18}" y2="{feet}"/><line x1="{x}" y1="{feet - 25}" x2="{x + 18}" y2="{feet}"/></g>')
    o += t(x, feet + 26, name, 20, "700", halo=True)
    if note:
        o += t(x, feet + 46, note, 15, fill=MUTED, style="italic", halo=True)
    return o


def build(spec):
    cols = spec["cols"]
    rows = max(r for c in cols for _, r in c)
    ncol = len(cols)
    left = [a for a in spec["actors"] if a[1] == "L"]
    right = [a for a in spec["actors"] if a[1] == "R"]
    margin_l = SIDE + 60 if left else 50
    margin_r = SIDE + 110 if right else 50
    box_x1 = margin_l
    col_x = [box_x1 + BOX_PAD_X + RX + i * (2 * RX + COLGAP) for i in range(ncol)]
    box_x2 = col_x[-1] + RX + BOX_PAD_X + (60 if any(r[3] for r in spec["rels"]) and ncol == 1 else 0)
    W = int(box_x2 + margin_r)
    box_y1 = BAND_H + 30
    y0 = box_y1 + BOX_TOP + RY
    POS = {uc: (col_x[i], y0 + r * ROW) for i, c in enumerate(cols) for uc, r in c}
    box_y2 = y0 + rows * ROW + RY + BOX_BOTTOM
    gens = spec.get("gens", [])
    H = int(box_y2 + 40)
    W = max(W, 900)

    o = [f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}" font-family="Helvetica, Arial, sans-serif">',
         f'<rect width="{W}" height="{H}" fill="{PAPER}"/>',
         '<defs><marker id="gen" viewBox="0 0 14 14" refX="13" refY="7" markerWidth="20" markerHeight="20" orient="auto" markerUnits="userSpaceOnUse">'
         f'<path d="M0,0 L14,7 L0,14 Z" fill="{PAPER}" stroke="{INK}" stroke-width="1.6"/></marker>'
         '<marker id="dep" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="13" markerHeight="13" orient="auto" markerUnits="userSpaceOnUse">'
         f'<path d="M0,0 L12,6 L0,12" fill="none" stroke="{INK}" stroke-width="1.8"/></marker></defs>']

    # heading band
    o.append(f'<rect x="0" y="0" width="{W}" height="{BAND_H}" fill="{BAND}"/>')
    o.append(t(28, 42, spec["head"], 27, "700", fill=PAPER, anchor="start"))
    o.append(t(W - 28, 41, f'Snippet use-case diagram · {spec["ucs"]}', 17, fill=SUB, anchor="end"))

    # system boundary
    o.append(f'<rect x="{box_x1}" y="{box_y1}" width="{box_x2 - box_x1}" height="{box_y2 - box_y1}" rx="16" fill="#F7F9FC" stroke="{INK}" stroke-width="2.6"/>')
    o.append(t((box_x1 + box_x2) / 2, box_y1 + 36, spec["system"], 21, "700"))

    # actors
    APOS = {}
    for side, group in (("L", left), ("R", right)):
        x = box_x1 - SIDE if side == "L" else box_x2 + SIDE
        for name, _, links, note, yrow, labels in group:
            y = y0 + yrow * ROW if yrow is not None else sum(POS[u][1] for u in links) / len(links)
            APOS[name] = (x, y)
            for uc in links:
                cx, cy = POS[uc]
                ex = cx - RX if side == "L" else cx + RX
                o.append(f'<line x1="{x + (26 if side == "L" else -26)}" y1="{y}" x2="{ex}" y2="{cy}" stroke="{LINE}" stroke-width="2"/>')
                if uc in labels:
                    mx = x + (ex - x) * 0.55
                    my = y + (cy - y) * 0.55
                    o.append(t(mx, my - 8, labels[uc], 15, fill=MUTED, style="italic", halo=True))

    # generalisation: child drawn under its parent, arrow up to the parent
    for child, parent in gens:
        px, py = APOS[parent]
        cy = py + 290
        APOS[child] = (px, cy)
        H = max(H, int(cy + 105))
        o.append(f'<path d="M{px},{cy - 36} V{py + 96}" fill="none" stroke="{INK}" stroke-width="2.2" marker-end="url(#gen)"/>')

    # relations between use cases (dashed, open arrow)
    for a, b, stereo, note in spec["rels"]:
        ax, ay = POS[a]
        bx, by = POS[b]
        if ax == bx:   # same column: straight vertical arrow on the oval centre, label at the side
            s, e = (ay - RY, by + RY) if ay > by else (ay + RY, by - RY)
            o.append(f'<line x1="{ax}" y1="{s}" x2="{bx}" y2="{e}" stroke="{INK}" stroke-width="1.8" stroke-dasharray="8 6" marker-end="url(#dep)"/>')
            my = (s + e) / 2
            o.append(t(ax + 14, my - 2, stereo, 15, "700", anchor="start"))
            if note:
                o.append(t(ax + 14, my + 16, note, 14, fill=MUTED, style="italic", anchor="start"))
        else:          # other column: from the facing tips
            sx = ax - RX if bx < ax else ax + RX
            ex = bx + RX if bx < ax else bx - RX
            o.append(f'<line x1="{sx}" y1="{ay}" x2="{ex + 4}" y2="{by}" stroke="{INK}" stroke-width="1.8" stroke-dasharray="8 6" marker-end="url(#dep)"/>')
            o.append(t(sx + (ex - sx) * 0.45, ay + (by - ay) * 0.45 - 7, stereo, 14, "700", halo=True))

    # use cases
    for uc, (x, y) in POS.items():
        o.append(f'<ellipse cx="{x}" cy="{y}" rx="{RX}" ry="{RY}" fill="{PAPER}" stroke="{INK}" stroke-width="2"/>')
        lines = UC[uc].split("\n")
        top = y - (len(lines) + 1) * 19 / 2 + 15
        o.append(t(x, top, uc, 14, "700", fill=MUTED))
        for i, r in enumerate(lines):
            o.append(t(x, top + 19 * (i + 1), r, 17))

    for name, (x, y) in APOS.items():
        note = next((a[3] for a in spec["actors"] if a[0] == name), None)
        o.append(actor_svg(name, x, y, note))
    o.append("</svg>")
    o[0] = f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}" font-family="Helvetica, Arial, sans-serif">'
    o[1] = f'<rect width="{W}" height="{H}" fill="{PAPER}"/>'
    return "\n".join(o), W, H


def render(svg_path, png_path, W, H):
    chrome = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
    if not os.path.exists(chrome):
        return False
    html = svg_path + ".render.html"
    with open(html, "w") as f:
        f.write(f'<html><body style="margin:0"><img src="{os.path.basename(svg_path)}" width="{W}" height="{H}"></body></html>')
    subprocess.run([chrome, "--headless", "--disable-gpu", "--hide-scrollbars", f"--window-size={W},{H}",
                    "--force-device-scale-factor=2", f"--screenshot={png_path}", "file://" + html],
                   check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    os.remove(html)
    return True


def main():
    for name, spec in SNIPPETS.items():
        svg, W, H = build(spec)
        sp = os.path.join(HERE, name + ".svg")
        with open(sp, "w", encoding="utf-8") as f:
            f.write(svg)
        ok = render(sp, os.path.join(HERE, name + ".png"), W, H)
        print("wrote", name, f"{W}x{H}", "png" if ok else "(svg only)")


if __name__ == "__main__":
    main()
