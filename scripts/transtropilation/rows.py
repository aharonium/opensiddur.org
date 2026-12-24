"""Rows for the megillot and Jonah: the row breaks of a post already on the site.

Aharon's rule, 23 December 2026: the parashot follow Tzemaḥ Yoreh's posts; the
megillot follow the comparative megillah posts; where the site has none (Qohelet),
rows follow the chapters and paragraph breaks of Miqra al pi ha-Mesorah.

Post: (the post whose rows it follows, the verse that starts each row).
"b" is the second part of a verse that is divided between two rows.
"""
ROWS = {
    # Shir haShirim; Paltiel Birnbaum
    24467: (15069, """
        1:1 1:2 1:5 1:7 1:8 1:12 1:15 1:16 2:1 2:2 2:3 2:8 2:10 2:15 2:16 3:1 3:5 3:6 4:1 4:8 4:16 5:1 5:2 5:9 5:10 6:1 6:2 6:4
        6:11 7:1 7:1b 7:2 7:11 8:1 8:3 8:5 8:5b 8:8 8:10 8:11 8:13 8:14
    """.split()),
    # Eikhah; David Seidenberg, and Isaac Gantwerk Mayer (52155) the same
    20739: (14238, """
        1:1 1:2 1:3 1:4 1:5 1:6 1:7 1:8 1:9 1:10 1:11 1:12 1:13 1:14 1:15 1:16 1:17 1:18 1:19 1:20 1:21 1:22 2:1 2:2 2:3 2:4 2:5
        2:6 2:7 2:8 2:9 2:10 2:11 2:12 2:13 2:14 2:15 2:16 2:17 2:18 2:19 2:20 2:21 2:22 3:1 3:4 3:7 3:10 3:13 3:16 3:19 3:22
        3:25 3:28 3:31 3:34 3:37 3:40 3:43 3:46 3:49 3:52 3:55 3:58 3:61 3:64 4:1 4:2 4:3 4:4 4:5 4:6 4:7 4:8 4:9 4:10 4:11 4:12
        4:13 4:14 4:15 4:16 4:17 4:18 4:19 4:20 4:21 4:22 5:1 5:2 5:3 5:4 5:5 5:6 5:7 5:8 5:9 5:10 5:11 5:12 5:13 5:14 5:15 5:16
        5:17 5:18 5:19 5:20 5:21 5:22
    """.split()),
    # Esther; Seder Megillat Esther
    23716: (2710, """
        1:1 1:5 1:9 1:10 1:13 1:16 1:21 2:1 2:5 2:8 2:10 2:12 2:15 2:19 2:21 2:23 3:1 3:2 3:4 3:7 3:8 3:12 3:14 3:15 4:1 4:4 4:6
        4:9 4:13 4:15 4:17 5:1 5:2 5:4 5:5 5:7 5:9 5:14 6:1 6:2 6:4 6:6 6:10 6:12 7:1 7:2 7:3 7:5 7:8 8:1 8:3 8:7 8:15 9:1 9:3
        9:7 9:11 9:13 9:16 9:20 9:26 9:29 9:32 10:1
    """.split()),
    # Rut; Yehoyesh Blumgarten
    31527: (13605, """
        1:1 1:3 1:5 1:8 1:9b 1:14 1:18 1:22 2:1 2:2 2:3 2:10 2:14b 2:17 2:23 3:1 3:6 3:14 3:15 3:16 4:1 4:2 4:7 4:8 4:13 4:16
        4:18
    """.split()),
    # Jonah; J.R.R. Tolkien
    27471: (21311, """
        1:1 1:3 1:5 1:6 1:7 1:8 1:10 1:13 2:1 2:3b 2:11 3:1 3:3 3:4 3:6 3:10 4:1 4:2 4:4 4:5 4:6 4:9
    """.split()),
}

# Where a verse is divided: the first Hebrew word of the second part, and the English that begins it
DIVIDED = {
    (31527, '1:9'): ('ותשאנה', 'They lifted up'),
    (31527, '2:14'): ('ותשב', '[So she sat down]'),
    (24467, '7:1'): ('מה־תחזו', '“[Why will you gaze]'),
    (24467, '8:5'): ('תחת', 'Under [the apricot'),
    (27471, '2:3'): ('קראתי', '“[I called out]'),
}
