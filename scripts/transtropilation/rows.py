"""Rows for the megillot and Jonah: the row breaks of a post already on the site.

Aharon's rule, 23 December 2026: the parashot follow Tzemaḥ Yoreh's posts; the
megillot follow the comparative megillah posts; where the site has none (Qohelet),
rows follow the chapters and paragraph breaks of Miqra al pi ha-Mesorah.

Post: (the post whose rows it follows, the verse that starts each row, or None for every verse).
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
    # Haftarot. Yom Kippur morning; Arthur Waskow
    21425: (3914, "57:14 57:15b 57:16 57:17 57:20 58:1 58:2b 58:3 58:4 58:5 58:6 58:6b 58:7 58:8 58:9b 58:10b 58:11b 58:13 58:14 58:14b".split()),
    # each verse has a row: second day of Shavuot, with the Targum; two weeks of mourning, with a Spanish translation
    31537: (37102, None),
    32921: (57379, None),
    32924: (57379, None),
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
    (21425, '57:15'): ('מרום', 'In a high'),
    (21425, '58:2'): ('ישאלוני', '[they ask of Me]'),
    (21425, '58:6'): ('פתח', 'Break open'),
    (21425, '58:9'): ('אם־תסיר', 'If you remove'),
    (21425, '58:10'): ('וזרח', 'then will shine'),
    (21425, '58:11'): ('והיית', 'You shall be'),
    (21425, '58:14'): ('כי', '[for indeed]'),
    (27471, '2:3'): ('קראתי', '“[I called out]'),
    # parashot: the Hebrew post already divides the verse, so only the English is needed, with one entry for each further row
    (22221, '21:17'): (None, '[Then called]'),
    (22241, '24:58'): (None, '[And she replied]'),
    (22475, '25:33'): (None, 'And he swore'),
    (22475, '27:1'): (None, 'and Esau replied'),
    (22475, '27:18'): (None, 'Isaac answered'),
    (22475, '27:20'): (None, '[And Jacob replied]'),
    (22475, '27:24'): (None, 'He answered'),
    (22475, '27:25'): (None, '[He brought it to Isaac]'),
    (22475, '27:32'): (None, '[And Esau said]'),
    (22662, '35:22'): (None, 'Now the number'),
    (22761, '40:8'): (None, 'And responding to them'),
    (22884, '45:4'): (None, '[And they came close]'),
    (22884, '47:3'): (None, 'They answered Pharaoh'),
    (23241, '12:27'): (None, 'Then they bowed down'),
    (23314, '15:1'): (None, '“[I will sing]'),
    (25788, '13:4'): (None, 'for the tribe'),
    (25788, '14:10'): (None, 'But the glory'),
    (25837, '20:20'): (None, '[And there came out]'),
    (25837, '21:18'): (None, '[Then from the desert]'),
    (25933, '22:4'): (None, '[Now it happened that Balak]'),
    (26413, '5:17'): (None, '[You must not commit]', '[You must not] steal', 'Do not testify'),
    (26413, '5:18'): (None, 'and do not desire the house'),
    (27388, '33:2'): (None, 'YHWH—[from Sinai]'),
}
