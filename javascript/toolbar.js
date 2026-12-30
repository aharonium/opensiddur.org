// toolbar.js
// Version: 1.19.0
// by Aharon Varady (for the Open Siddur Project)
//
// Builds the per-table toolbar: one visibility checkbox per column, a
// "Show Line Numbers" toggle, and a "Toggle View" button that switches
// between table and stacked layout. A table with cantillated text also gets
// a "Hide T'amim" button, and a table with divine names in Hebrew a menu for
// each kind (the four-letter Name, the names from El) of other ways to write
// them (see shemot.json), and one button that makes all the names in Hebrew
// letters that may not be erased geniza-friendly, by a hyphen. After its buttons is a like menu for the Name in the
// translation, where a post marks the words that stand for it:
//   <span class="divine-referent" data-name="yhvh">the Lord</span>
// and one for the names from El, with the Hebrew word that stands opposite:
//   <span class="divine-referent" data-name="el" data-hebrew="אֱלֹהֵינוּ">our God</span>
//  A table always keeps at least one column visible -- the checkbox for the last remaining visible column is
// disabled until another column's visibility is restored.
//
// Also builds each table's stacked-view support (formerly in
// autotagger.js, merged in here since it's really the same feature as the
// "Toggle View" button above -- everything to do with stacked view now
// lives in one place):
//   - A ".column-labels" block inserted above each table's <tbody>, with
//     one label per header column. In table view this sits above the
//     table unnoticed; in stacked view (once cells drop out of their
//     columns and no longer sit next to a visible header) it's the one
//     place on the page that still says what column A, B, C... meant.
//   - A page-wide "toggle every table into stacked view at once" button,
//     if the page has an element with id="stack-toggle-all" -- separate
//     from each table's own individual "Toggle View" button.
//
// IMPORTANT: column identity is tracked via a stable data-col-key attribute
// (derived from the header text), not by the column's position in the DOM.
// dragtable.js physically moves <td>/<th> nodes when a user drags a header,
// which changes their index but NOT their data-col-key -- so a checkbox
// keeps controlling the same logical column no matter where the user has
// dragged it. (Previously this used a numeric index captured once at page
// load, which went stale the moment a column was dragged.)

var toolbarVersion = "1.19.0";

// Whether a tab at the top of the window gives the toolbar once it has scrolled out of view
const HAS_TAB = true;
// The picture on the tab, if the page doesn't name an icon of the site
const TAB_LOGO = "/wp-content/uploads/2015/03/Open-Siddur-Project-Logo-2015-5509b4bdv1_site_icon.png";

document.addEventListener("DOMContentLoaded", function () {
  document.querySelectorAll(".toggleable-table").forEach((table) => {
    const headerCells = Array.from(table.querySelectorAll("thead th"));
    if (headerCells.length === 0) return;

    const tbody = table.querySelector("tbody");
    if (!tbody) {
      console.warn("Toggleable table missing tbody:", table);
      return;
    }

    assignColumnKeys(table, headerCells);
    const toolbar = buildToolbar(table, headerCells);
    // Both in one box, so that the tab can tell how far they go
    const box = document.createElement("div");
    box.className = "table-with-toolbar";
    table.parentNode.insertBefore(box, table);
    box.append(toolbar, table);
    if (HAS_TAB) addToTab(box, toolbar);
    buildColumnLabels(table, headerCells, tbody);

    // If dragtable.js reorders columns, re-sync the toolbar's checkbox order
    // so it visually matches the table's new left-to-right column order.
    // (Purely cosmetic -- toggling already works correctly without this,
    // since it's keyed off data-col-key rather than position.)
    table.addEventListener("dragtable:columnMoved", () => {
      syncToolbarOrder(table, toolbar);
    });
  });

  setupGlobalStackToggle();
});

// Give every header cell a stable, human-readable key (e.g. "source-hebrew"),
// and stamp that same key onto every cell in that column, across every row
// (thead, tbody, tfoot). Duplicate/blank headers get a numeric suffix.
function assignColumnKeys(table, headerCells) {
  const usedKeys = new Set();

  headerCells.forEach((th, i) => {
    const base = slugify(th.textContent.trim());
    let key = base;
    let n = 2;
    while (usedKeys.has(key)) {
      key = base + "-" + n++;
    }
    usedKeys.add(key);
    th.dataset.colKey = key;

    table.querySelectorAll("tr").forEach((row) => {
      const cell = row.children[i];
      if (cell) cell.dataset.colKey = key;
    });
  });
}

function slugify(text) {
  const base = text
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
  return base || "col";
}

function buildToolbar(table, headerCells) {
  const toolbar = document.createElement("div");
  toolbar.className = "table-toolbar";
  addStyle();
  // Two lines: how the table is shown, and how its text is written
  const viewRow = document.createElement("div");
  viewRow.className = "toolbar-row toolbar-view";
  const textRow = document.createElement("div");
  textRow.className = "toolbar-row toolbar-text";
  toolbar.append(viewRow, textRow);
  const checkboxes = [];

  const toggleButton = document.createElement("button");
  toggleButton.type = "button";
  toggleButton.textContent = "Toggle View";
  toggleButton.className = "stack-toggle";
  toggleButton.addEventListener("click", () => {
    table.classList.toggle("stack-view");
  });
  viewRow.appendChild(toggleButton);

  headerCells.forEach((th) => {
    const key = th.dataset.colKey;
    const label = th.textContent.trim();

    const checkbox = document.createElement("input");
    checkbox.type = "checkbox";
    checkbox.checked = true;
    checkbox.dataset.colKey = key;
    checkboxes.push(checkbox);

    const span = document.createElement("span");
    span.dataset.colKey = key;
    span.appendChild(checkbox);
    span.append(" " + label);
    viewRow.appendChild(span);

    checkbox.addEventListener("change", () => {
      table.querySelectorAll('[data-col-key="' + key + '"]').forEach((cell) => {
        cell.style.display = checkbox.checked ? "" : "none";
      });
      // Let colresize.js (if loaded) know, so it can collapse/restore the
      // matching <col> and avoid leaving an empty-width gap behind.
      table.dispatchEvent(
        new CustomEvent("table:columnVisibilityChanged", {
          detail: { colKey: key, visible: checkbox.checked },
        })
      );
      updateLastVisibleGuard(checkboxes);
    });
  });

  updateLastVisibleGuard(checkboxes);

  // Line numbers are off by default (see linenumbers.js); this just flips
  // a class, so it works regardless of whether linenumbers.js has run yet.
  const lineNumberButton = document.createElement("button");
  lineNumberButton.textContent = "Show Line Numbers";
  lineNumberButton.className = "line-number-toggle";
  lineNumberButton.addEventListener("click", () => {
    table.classList.toggle("show-line-numbers");
  });
  viewRow.appendChild(lineNumberButton);

  const reader = createTextReader(table);
  addTeamimButton(table, textRow, reader);
  addShemotMenus(table, textRow, reader);

  return toolbar;
}

// ---------------------------------------------------------------------------
// What a reader may change in the text itself: t'amim and divine names.
//
// Both work on the same words, so both go through here. The published text of
// every text node is kept, and what is shown is always made afresh from it:
// first the names, then the t'amim. So they can be switched in any order, and
// switching everything back gives the published text. Only the page being read
// changes, never the post.
// ---------------------------------------------------------------------------

// The accents are U+0591-U+05AE. Everything else stays: vowels, meteg (and
// siluq, the same character), maqaf, paseq, sof pasuq, rafe, varika, and the
// geresh and gershayim that are punctuation (U+05F3, U+05F4), not accents.
const TEAMIM = /[\u0591-\u05AE]/;
const TEAMIM_ALL = /[\u0591-\u05AE]/g;
// In a cantillated translation the siluq is hidden with them: there it is only
// part of the melody. In Hebrew it always stays
const SILUQ_ON_LATIN = /(^|[\p{Script=Latin}][^\p{L}\s]*)\u05BD/gu;

function withoutTeamim(node) {
  const lang = node.parentElement.closest("[lang]");
  if (!lang || /^(he|heb|arc|jpa)\b|-Hebr\b/.test(lang.lang)) return (t) => t.replace(TEAMIM_ALL, "");
  // A name put here in Hebrew letters has the siluq of the word it replaces
  const siluq = node.parentElement.closest("[data-name]") ? /()\u05BD/g : SILUQ_ON_LATIN;
  return (t) => t.replace(TEAMIM_ALL, "").replace(siluq, "$1");
}

function createTextReader(table) {
  const published = new WeakMap(); // text node -> published text
  const shown = new WeakMap(); // text node -> text we put there
  const reader = { hasTeamim: false, hideTeamim: false, geniza: false, names: [], chosen: new Map(), menus: [], read: new Map() };

  // If something else has changed a text since, that is its text now
  reader.textOf = (node) => {
    if (!published.has(node) || node.nodeValue !== shown.get(node)) {
      published.set(node, node.nodeValue);
      shown.set(node, node.nodeValue);
    }
    return published.get(node);
  };

  reader.refresh = () => {
    table.querySelectorAll(".shem-text").forEach((rest) => rest.remove());
    const edits = new Map(); // text node -> [[start, end, pieces]]
    reader.placed = []; // names written another way in the translation
    reader.names.forEach((name) => {
      const chosen = wayToWrite(name, reader);
      if (!chosen) return;
      if (name.marked) collectMarked(table, name, chosen, reader, edits);
      else collectEdits(table, name, chosen, reader, edits);
    });
    pairNames(reader);

    textNodes(table).forEach((node) => {
      // The text in pieces: strings, and elements for what needs a style
      const text = reader.textOf(node);
      const pieces = [];
      let at = 0;
      (edits.get(node) || [])
        .sort((a, b) => a[0] - b[0])
        .forEach(([start, end, written]) => {
          if (start < at) return;
          pieces.push(text.slice(at, start), ...written);
          at = end;
        });
      pieces.push(text.slice(at));

      // Plain text stays in its own node. From the first styled piece on, it
      // goes into an element after it, which the next refresh takes away.
      let plain = pieces.findIndex((piece) => typeof piece !== "string");
      if (plain === -1) plain = pieces.length;
      const teamim = reader.hideTeamim ? withoutTeamim(node) : (t) => t;
      const first = teamim(pieces.slice(0, plain).join(""));
      if (node.nodeValue !== first) node.nodeValue = first;
      shown.set(node, first);

      if (plain < pieces.length) {
        const rest = document.createElement("span");
        rest.className = "shem-text";
        rest.append(...pieces.slice(plain).map((piece) => styledPiece(piece, teamim)));
        node.after(rest);
      }
    });
    joinHebrew(table);
  };

  return reader;
}

// Names in Hebrew letters that stand side by side in a translation have to read
// from right to left together, as one phrase. So they aren't isolated from each
// other; only at each end of such a phrase does the stylesheet put a mark (see
// shem-first and shem-last), which keeps numbers and signs around it in place.
function joinHebrew(table) {
  const names = [...table.querySelectorAll(".shem-hebrew")];
  const together = (one, next) => {
    if (!one || !next || one.closest("p, div, td, li") !== next.closest("p, div, td, li")) return false;
    const between = document.createRange();
    between.setStartAfter(one);
    between.setEndBefore(next);
    return /^[\s\u00A0,]*$/.test(between.toString());
  };
  names.forEach((name, i) => {
    name.classList.toggle("shem-first", !together(names[i - 1], name));
    name.classList.toggle("shem-last", !together(name, names[i + 1]));
  });
}

// The table's own text nodes, without what refresh() has put beside them
function textNodes(table) {
  const nodes = [];
  const walker = document.createTreeWalker(table, NodeFilter.SHOW_TEXT);
  while (walker.nextNode()) {
    if (!walker.currentNode.parentElement.closest(".shem-text")) nodes.push(walker.currentNode);
  }
  return nodes;
}

// A piece is a string, or { className, content }, content being pieces again.
// With a press function it is a button that the reader can click or tab to
function styledPiece(piece, teamim) {
  if (typeof piece === "string") return teamim(piece);
  const span = document.createElement("span");
  span.className = piece.className;
  if (piece.lang) span.lang = piece.lang;
  span.append(...piece.content.map((inner) => styledPiece(inner, teamim)));
  if (piece.press) {
    span.title = piece.title;
    span.dataset.at = piece.at;
    span.tabIndex = 0;
    span.setAttribute("role", "button");
    span.setAttribute("aria-pressed", String(piece.pressed));
    span.addEventListener("click", piece.press);
    span.addEventListener("keydown", (event) => {
      if (event.key !== "Enter" && event.key !== " ") return;
      event.preventDefault();
      piece.press();
    });
  }
  return span;
}

function addTeamimButton(table, toolbar, reader) {
  reader.hasTeamim = TEAMIM.test(table.textContent);
  if (!reader.hasTeamim) return;

  const button = document.createElement("button");
  button.type = "button";
  button.className = "teamim-toggle";
  button.textContent = "Hide \u1E6C\u2019am\u00EDm";
  button.addEventListener("click", () => {
    reader.hideTeamim = !reader.hideTeamim;
    reader.menus.forEach((fill) => fill());
    reader.refresh();
    table.classList.toggle("teamim-hidden", reader.hideTeamim);
    button.textContent = (reader.hideTeamim ? "Show" : "Hide") + " \u1E6C\u2019am\u00EDm";
  });
  toolbar.appendChild(button);
}

// The names, and the ways to write them, are in this file, so that they can
// be added to without changing this script. Its own "about" explains how.
const SHEMOT_URL = "/wp-content/scripts/shemot.json";
let shemotRequest = null;

function loadShemot() {
  if (!shemotRequest) {
    shemotRequest = fetch(SHEMOT_URL, { cache: "no-cache" })
      .then((response) => {
        if (!response.ok) throw new Error(response.status);
        return response.json();
      })
      .then((data) => Object.assign(data.names.map((name) => prepareName(name, data.names)), { geniza: data.geniza }))
      .catch((error) => {
        console.warn("toolbar.js: no menu of divine names:", SHEMOT_URL, error);
        return [];
      });
  }
  return shemotRequest;
}

function addShemotMenus(table, toolbar, reader) {
  if (hebrewBlocks(table).size === 0 && !table.querySelector("[data-name]")) return;

  loadShemot().then((names) => {
    let sacred = false; // whether there is anything here for the button for hyphens to change
    const menus = new Map(); // name -> its menu
    names.forEach((name) => {
      // Offer everything if there is a name here, so that the menu is the same
      // in every table. Only a way marked onlyIfNeeded has to change something
      const found = new Set();
      let teamimHere = reader.hasTeamim;
      if (name.marked) {
        const marked = markedWords(table, name);
        marked.forEach((word) => found.add(word.textContent));
        teamimHere = marked.some((word) => TEAMIM.test(word.textContent));
      } else {
        hebrewBlocks(table).forEach((nodes, block) => {
          findNames(name, block, nodes, reader).forEach((m) => found.add(m.form));
          if (findNames(name, block, nodes, reader, true).some((m) => !isSafeForm(name, m.form))) sacred = true;
        });
      }
      const offered = name.alternates.filter(
        (alternate) => !alternate.genizaWay && (!alternate.onlyIfNeeded || [...found].some((form) => !alternate.formSet.has(form)))
      );
      if (found.size > 0 || !name.marked) reader.names.push(name);
      if (found.size === 0) return;
      if (name.marked && offered.some(isSacred)) sacred = true;
      // Some names have no menu, and only follow the checkbox
      if (name.menu === false || offered.length === 0) return;

      const select = document.createElement("select");
      select.className = "shemot-menu";
      if (!name.marked) {
        select.lang = "he";
        select.dir = "rtl";
      }
      select.title = name.title || "";
      select.setAttribute("aria-label", name.title || name.label);

      // An afikomen: ways of writing that can't carry t'amim are only to be
      // found where there are none, or once they have been hidden
      const fill = () => {
        const showing = teamimHere && !reader.hideTeamim;
        const now = offered.filter((alternate) => !(alternate.withoutTeamim && showing));
        if (!now.includes(reader.chosen.get(name))) reader.chosen.set(name, null);
        select.replaceChildren(new Option(name.label, ""));
        now.forEach((alternate) => {
          const option = new Option(alternate.label || alternate.text, String(name.alternates.indexOf(alternate)));
          option.className = alternate.className || "";
          option.selected = alternate === reader.chosen.get(name);
          select.add(option);
        });
        dress();
      };
      // The closed menu shows the choice in its own font too
      const dress = () => {
        select.className = ("shemot-menu " + (name.marked ? "shemot-marked " : "") + select.selectedOptions[0].className).trim();
      };
      select.addEventListener("change", () => {
        reader.chosen.set(name, name.alternates[select.value] || null);
        dress();
        reader.refresh();
      });
      fill();
      reader.menus.push(fill);
      menus.set(name, select);
    });
    // Each Hebrew menu with the one for its translation after it, then those without a Hebrew one
    const hebrewOf = (name) => names.find((other) => !other.marked && (other.id === name.alternatesFrom || (other.root && other.root === name.rootOf)));
    const pairs = new Map();
    menus.forEach((select, name) => {
      const first = name.marked && menus.has(hebrewOf(name)) ? hebrewOf(name) : name;
      pairs.set(first, [...(pairs.get(first) || []), select]);
    });
    [...pairs]
      .sort(([a], [b]) => Boolean(a.marked) - Boolean(b.marked))
      .forEach(([, selects]) => {
        const pair = document.createElement("span");
        pair.className = "toolbar-pair";
        pair.append(...selects);
        toolbar.append(pair);
      });
    if (sacred && names.geniza) addGenizaButton(toolbar, reader, names.geniza);
  });
}

const MARKS = "\\u0591-\\u05BD\\u05BF\\u05C1\\u05C2\\u05C4\\u05C5\\u05C7\\u034F\\u200D";
// Accents that stand at the head or the end of a word, whatever its stress
const AT_HEAD = /[\u059A\u05A0\u05AD]/;
const AT_END = /[\u0592\u0599\u05A9\u05AE]/;

// "and", "that", "when", then "to", "in", "like", "from" or "the"
const PREFIX =
  "(?:\u05D5[" + MARKS + "]*)?(?:[\u05DB\u05DE]?[" + MARKS + "]*\u05E9[" + MARKS + "]*)?" +
  "(?:(?:[\u05DC\u05DE][" + MARKS + "]*)?\u05D4[" + MARKS + "]*\u05BE?|[\u05DC\u05D1\u05DB\u05DE][" + MARKS + "]*\u05BE?)?";

function prepareName(name, names) {
  // The menu for the translation can offer all that a Hebrew menu does
  if (name.alternatesFrom) {
    const from = names.find((other) => other.id === name.alternatesFrom);
    name.alternates = [...name.alternates, ...from.alternates.map((alternate) => ({ ...alternate }))];
  }
  const skeletons = new Set();
  if (name.marked) {
    name.alternates.forEach((alternate) => (alternate.formSet = new Set([alternate.text])));
    if (name.whole) name.root = names.find((other) => other.root === name.rootOf);
    else if (name.hebrew) {
      name.root = names.find((other) => other.root === name.rootOf);
      const loose = (w) => [...w].map((c) => (c === " " ? "\\s+" : c.replace(/[.*+?^${}()|[\]\\]/g, "\\$&") + "[" + MARKS + "]*")).join("");
      const words = [...name.words].sort((a, b) => b.length - a.length).map(loose).join("|");
      name.word = new RegExp("(?<![\\p{L}\\p{M}])(?:" + words + ")(?![\\p{L}])", "iu");
      const list = ["my", "our", "your", "thy", "thine", "their", "his", "her", "its"].map(loose).join("|");
      name.before = new RegExp("(?<![\\p{L}\\p{M}])(?:(" + ["the", "an", "a"].map(loose).join("|") + ")\\s+)?(?:(" + list + ")\\s+)?$", "iu");
      // Words that translate one of these names only where they are tagged for it, such as "Lord"
      const others = [...(name.standIns || [])].sort((a, b) => b.length - a.length).map(loose).join("|");
      name.other = others ? new RegExp("(?<![\\p{L}\\p{M}])(?:" + others + ")(?![\\p{L}])", "iu") : /(?!)/;
      name.after = new RegExp("^\\s+" + loose("of") + "(?![\\p{L}])", "iu");
    }
    return name;
  }
  name.genizaLetters = lettersOnly((name.alternates.find((alternate) => alternate.genizaWay) || { text: "" }).text).replace(/-/g, "");
  name.readAs = new Map(Object.entries(name.qere || {}).map(([form, qere]) => [vowelsOnly(form), qere]));
  name.alternates.forEach((alternate) => {
    alternate.formSet = new Set((alternate.forms || []).map(vowelsOnly));
    (alternate.forms || []).forEach((form) => skeletons.add(lettersOnly(form)));
  });
  name.otherForms = new Set((name.otherForms || []).map(vowelsOnly));
  name.otherForms.forEach((form) => skeletons.add(lettersOnly(form)));
  // Of a name with a root, the whole words are listed, and only the root changes
  if (name.root) {
    name.wordSet = new Set(name.words || []);
    name.formSet = new Set((name.forms || []).map(vowelsOnly));
    name.wordSet.forEach((word) => skeletons.add(word));
    name.formSet.forEach((form) => skeletons.add(lettersOnly(form)));
    (name.unpointed || []).map(preparePhrase).forEach(({ name: word }) => skeletons.add(word.slice(word.indexOf(name.root))));
    name.alternates.forEach((alternate) => (alternate.formSet = new Set([alternate.text])));
  }
  name.not = (name.notWhen || []).map(preparePhrase);
  name.plain = (name.unpointed || []).map(preparePhrase);
  name.either = (name.eitherWay || []).map(({ phrase, readings }) => ({ ...preparePhrase(phrase), readings }));
  name.only = new Map(Object.entries(name.onlyWhen || {}).map(([word, list]) => [word, list.map(preparePhrase)]));

  const spell = (letters) =>
    [...letters]
      .map((c) => c.replace(/[.*+?^${}()|[\]\\]/g, "\\$&") + (/[\u05D0-\u05EA\uFB4F]/.test(c) ? "[" + MARKS + "]*" : ""))
      .join("");
  const spelled = [...skeletons]
    .sort((a, b) => b.length - a.length)
    .map((letters) =>
      name.root
        ? "(?:" + name.alternates.map((a) => spell(a.text)).join("|") + ")" + spell(letters.slice(name.root.length))
        : spell(letters)
    );
  name.pattern = new RegExp(
    "(?<![\u05D0-\u05EA\u05F3\u05F4" + MARKS + "])(" + PREFIX + "(?:\u05D3[" + MARKS + "]*)?" + (name.joinedTo ? "(?:" + spell(name.joinedTo) + ")?" : "") + ")(" + spelled.join("|") + ")" +
      "(?![\u05D0-\u05EA\u05F3\u05F4" + MARKS + "])",
    "g"
  );
  const words = (list) => (list || []).map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")).join("|");
  const numbers = name.numbers || {};
  name.numberForms = new Set(numbers.forms || []);
  name.numberAfter = numbers.after ? new RegExp("(?:^|[^\u05D0-\u05EA])(?:" + words(numbers.after) + ")[\\s\u05BE]*$") : null;
  name.numberBefore = numbers.before ? new RegExp("^\\s*(?:" + words(numbers.before) + ")(?![\u05D0-\u05EA])") : null;
  return name;
}

function lettersOnly(text) {
  return text.replace(new RegExp("[" + MARKS + "]", "g"), "");
}

// Letters and vowels, without accents, meteg and joiners, with the marks of
// each letter in one order, so that two spellings can be compared
function vowelsOnly(text) {
  return splitLetters(text.replace(/[\u0591-\u05AF\u05BD\u034F\u200D]/g, ""))
    .map((l) => l.letter + [...l.marks].sort().join(""))
    .join("");
}

function splitLetters(text) {
  const letters = [];
  [...text].forEach((c) => {
    if (letters.length && new RegExp("[" + MARKS + "]").test(c)) letters[letters.length - 1].marks += c;
    else letters.push({ letter: c, marks: "" });
  });
  return letters;
}

// The text nodes of every Hebrew-letter text in the table, by paragraph or
// cell, leaving out footnotes
function hebrewBlocks(table) {
  const blocks = new Map();
  textNodes(table).forEach((node) => {
    const parent = node.parentElement;
    const lang = parent.closest("[lang]");
    if (!lang || !table.contains(lang) || !/^(he|heb|arc|jpa)\b|-Hebr\b/.test(lang.lang)) return;
    if (parent.closest('sup, script, style, [class*="footnote"]')) return;
    const block = parent.closest("p, div, td, th, li, h1, h2, h3, h4, h5, h6");
    if (!blocks.has(block)) blocks.set(block, []);
    blocks.get(block).push(node);
  });
  return blocks;
}

// Some letters are stored together with their point as one character, such as a vav with
// its holam (U+FB4B). Here they are taken apart, so that a name with one is recognized.
// place gives where a character was in the text as it is stored
function spellOut(text) {
  if (!/[\uFB1D-\uFB4E]/.test(text)) return { whole: text, place: (at) => at };
  let whole = "";
  const places = [];
  [...text].reduce((from, c) => {
    const apart = /[\uFB1D-\uFB4E]/.test(c) ? c.normalize("NFD") : c;
    for (let i = 0; i < apart.length; i++) places.push(apart === c ? from + i : from);
    whole += apart;
    return from + c.length;
  }, 0);
  places.push(text.length);
  return { whole, place: (at) => places[at] };
}

// Every place in a block where a name is written in one of the listed forms.
// Any other vocalisation is taken to be meant, and is left alone. Only for the
// geniza does it count too (everyForm): then the word just gets its hyphens.
function findNames(name, block, nodes, reader, everyForm) {
  const { whole, place } = spellOut(nodes.map((node) => reader.textOf(node)).join(""));
  const language = block.closest("[lang]").lang.split("-")[0];
  const found = [];
  for (const match of whole.matchAll(name.pattern)) {
    const [word, prefix, written] = match;
    const end = match.index + word.length;
    let either = null;
    let kept = false;
    let form = vowelsOnly(written);
    // The Aramaic prefix "of" stands before the full spelling only: other words begin like the rest
    if (!name.root && lettersOnly(prefix).includes("\u05D3") && lettersOnly(written) !== name.genizaLetters) continue;
    if (name.root) {
      // Compare the word as if its root were written in full
      const full = joinLetters(writeRoot(name, written, { text: name.root }));
      const letters = lettersOnly(full);
      form = vowelsOnly(full.replace(/[\u05C4\u05C5]/g, "")); // without the dots that mark an acrostic
      // Halleluyah, as one word, is the Name whatever its vowels
      const joinedOn = Boolean(name.joinedTo) && lettersOnly(prefix).endsWith(name.joinedTo);
      const plain = !joinedOn && !name.wordSet.has(letters) && !name.formSet.has(form);
      if (plain && form !== letters) continue;
      if (prefix.includes("\u05B9")) continue; // no prefix has a holam: sho'el, "asks"
      const around = wordsAround(whole, match.index, end);
      const matches = (phrase) => fitsPhrase(phrase, around, lettersOnly(prefix).replace("\u05BE", ""), letters);
      // Without vowels it could be another word, so only the phrases listed count, with the very prefix given
      if (plain && !name.plain.some((phrase) => phrase.name === lettersOnly(prefix) + letters && matches(phrase))) continue;
      either = name.either.find(matches) || null;
      if (!either && name.not.some(matches)) continue;
      if (name.only.has(letters) && !name.only.get(letters).some(matches)) continue;
    } else if (!name.otherForms.has(form) && !name.alternates.some((a) => a.formSet.has(form))) {
      kept = Boolean(everyForm) && lettersOnly(written) === name.genizaLetters;
      if (!kept) continue;
    }
    const only = (name.onlyIn || {})[form];
    if (only && !only.includes(language)) continue;
    if ((name.notWords || []).includes(lettersOnly(word))) continue;
    if (name.numberForms.has(lettersOnly(written))) {
      if (name.numberAfter && name.numberAfter.test(lettersOnly(whole.slice(Math.max(0, match.index - 30), match.index)))) continue;
      if (name.numberBefore && name.numberBefore.test(lettersOnly(whole.slice(end, end + 30)))) continue;
    }
    if (name.root) form = rootStyle(name, written).text;
    const start = match.index + prefix.length;
    found.push({ start: place(start), end: place(end), placeOf: (count) => place(start + count), prefix, written, form, either, kept });
  }
  return found;
}

// ---- geniza-friendly
//
// A page with one of these names in full may not be thrown away. With the button for hyphens on, every
// one of them is written with a hyphen, unless it is in a way that is no name in itself, such as
// an abbreviation. It counts for the names in Hebrew letters in the translation too.

function isSacred(alternate) {
  return !alternate.safe && !alternate.genizaWay && /[\u05D0-\u05EA\uFB4F]/.test(alternate.text);
}

function isSafeForm(name, form) {
  return name.alternates.some((alternate) => (alternate.safe || alternate.genizaWay) && alternate.formSet.has(form));
}

// The way to write a name now: the one chosen in its menu, if any, as far as the button for hyphens allows
function wayToWrite(name, reader) {
  const chosen = reader.chosen.get(name) || null;
  if (!reader.geniza || (chosen ? !isSacred(chosen) : name.marked)) return chosen;
  const way = (name.marked && name.root ? name.root : name).alternates.find((alternate) => alternate.genizaWay);
  if (!way) return chosen;
  return name.marked && name.root ? { ...chosen, text: way.text } : way;
}

function addGenizaButton(toolbar, reader, words) {
  const button = document.createElement("button");
  button.type = "button";
  button.className = "geniza-button";
  button.textContent = words.label;
  button.addEventListener("click", () => {
    reader.geniza = !reader.geniza;
    reader.refresh();
    button.textContent = reader.geniza ? words.labelBack : words.label;
  });
  const span = document.createElement("span");
  span.className = "geniza-toggle";
  span.append(button);
  if (words.note) addNote(span, words.label, words.note);
  toolbar.append(span);
}

// ---- the toolbar's own styles, beside those of the theme

function addStyle() {
  if (document.getElementById("toolbar-style")) return;
  const style = document.createElement("style");
  style.id = "toolbar-style";
  style.textContent = `
.table-toolbar { flex-direction: column; gap: .5em; box-sizing: border-box; }
.toolbar-row, .toolbar-pair { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; }
.toolbar-row { gap: .5em .8em; max-width: 100%; }
.toolbar-row:empty { display: none; }
.toolbar-pair { gap: .3em; max-width: 100%; }
.table-toolbar button, .table-toolbar select { font-size: .85rem; line-height: 1.35; }
.table-toolbar select { max-width: 100%; field-sizing: content; }
.table-with-toolbar [id] { scroll-margin-top: 5em; }
.toolbar-drawer { position: fixed; left: 0; right: 0; top: 0; z-index: 9990; display: flex; flex-direction: column; align-items: center; pointer-events: none; }
.toolbar-drawer[hidden] { display: none; }
.toolbar-drawer > * { pointer-events: auto; }
.toolbar-drawer .table-toolbar { margin: 0; max-width: 100%; max-height: 65vh; overflow-y: auto; justify-content: flex-start; padding: .6em 3.2em; border-top: 0; border-radius: 0 0 8px 8px; box-shadow: 0 4px 14px rgba(0, 0, 0, .35); }
.toolbar-tab { display: flex; align-items: center; gap: .45em; margin: 0; padding: .25em .9em .3em .6em; border: 0; border-radius: 0 0 8px 8px; background: #F09A2A; color: #fff; font: 1.05rem/1.3 'Simple', sans-serif !important; cursor: pointer; box-shadow: 0 2px 6px rgba(0, 0, 0, .3); }
.toolbar-tab:hover { filter: brightness(1.06); }
.toolbar-tab:focus-visible { outline: 2px solid #fff; outline-offset: -4px; }
.toolbar-tab img { width: 1.45em; height: 1.45em; margin: 0; padding: 0; border: 0; border-radius: 50%; }
.toolbar-tab[hidden], .toolbar-panel[hidden] { display: none; }
.toolbar-panel { position: relative; max-width: calc(100vw - 16px); }
.toolbar-panel > img { position: absolute; top: .5em; left: .6em; z-index: 1; width: 1.9em; height: 1.9em; margin: 0; padding: 0; border: 0; border-radius: 50%; }
.toolbar-close { position: absolute; top: .55em; right: .6em; z-index: 1; box-sizing: border-box; width: 1.7em; height: 1.7em; margin: 0; padding: 0; border: 1px solid currentColor; border-radius: 4px; background: transparent; color: inherit; font: 1em/1 sans-serif; cursor: pointer; }
.table-toolbar .toolbar-note-button { min-width: 0; width: 1.5em; height: 1.5em; padding: 0; margin: 0 0 0 .4em; border: 1px solid currentColor; border-radius: 50%; background: transparent; color: inherit; font: italic bold .8em/1 Georgia, serif; vertical-align: middle; cursor: help; }
.toolbar-note { position: absolute; z-index: 9999; box-sizing: border-box; width: min(36em, calc(100vw - 24px)); max-height: 70vh; overflow: auto; padding: .9em 2.4em .9em 1.1em; border: 1px solid #b5b5b5; border-radius: 8px; background: #fff; color: #222; box-shadow: 0 4px 18px rgba(0, 0, 0, .25); font-size: 1rem; line-height: 1.5; text-align: left; cursor: auto; user-select: text; -webkit-user-select: text; }
.toolbar-note[hidden] { display: none; }
.toolbar-note p { margin: 0; }
.toolbar-note button { position: absolute; top: .3em; right: .4em; min-width: 0; padding: .1em .45em; border: 0; background: transparent; color: inherit; font-size: 1.2em; line-height: 1.2; cursor: pointer; user-select: none; -webkit-user-select: none; }
html[data-theme="dark"] .toolbar-note { background: #222; color: #ececec; border-color: #555; }
@media print { .toolbar-drawer, .toolbar-note { display: none; } }`;
  document.head.append(style);
}

// ---- a tab for the toolbar
//
// Once the toolbar has scrolled out of view, a tab hangs at the top of the window for as long
// as its table is being read. Pressing it brings the toolbar there in its stead, with the logo
// at its head and an x at its end. The x, or Escape, puts it back. There is one tab for all the tables of a page: it gives the toolbar
// of the one that is being read. It stands in the body, so that no box around the table can
// keep it from its place.

const tabbed = []; // every table's box and toolbar
let drawer = null;

function addToTab(box, toolbar) {
  const entry = { box, toolbar, place: document.createElement("div") };
  tabbed.push(entry);
  if (!drawer) drawer = makeDrawer();
  keepLine(entry, () => drawer.opened === entry);
  drawer.update();
}

function makeDrawer() {
  const element = document.createElement("div");
  element.className = "toolbar-drawer";
  element.hidden = true;
  const tab = document.createElement("button");
  tab.type = "button";
  tab.className = "toolbar-tab";
  tab.title = "Show the toolbar of this table";
  // On the tab itself, since dark mode gives every button orange letters under the mouse
  tab.style.setProperty("color", "#fff", "important");
  tab.style.setProperty("background", "#F09A2A", "important");
  const icon = document.querySelector('link[rel~="icon"][sizes="192x192"]') || document.querySelector('link[rel~="icon"]');
  const makeLogo = () => {
    const logo = document.createElement("img");
    logo.alt = "";
    logo.addEventListener("error", () => {
      if (logo.getAttribute("src") === TAB_LOGO) logo.remove();
      else logo.src = TAB_LOGO;
    });
    logo.src = icon ? icon.href : TAB_LOGO;
    return logo;
  };
  tab.append(makeLogo(), "toolbar");

  const panel = document.createElement("div");
  panel.className = "toolbar-panel";
  panel.hidden = true;
  const x = document.createElement("button");
  x.type = "button";
  x.className = "toolbar-close";
  x.textContent = "\u00D7";
  x.title = "Close the toolbar";
  x.setAttribute("aria-label", x.title);
  panel.append(makeLogo(), x);
  element.append(tab, panel);
  document.body.append(element);

  const self = { opened: null, current: null, update: null };

  const close = () => {
    const { opened } = self;
    if (!opened) return;
    self.opened = null;
    opened.place.replaceWith(opened.toolbar);
    panel.hidden = true;
    tab.hidden = false;
  };
  const open = (entry) => {
    // Its room in the page is kept, so that the text doesn't move
    const style = getComputedStyle(entry.toolbar);
    entry.place.style.cssText = `height:${entry.toolbar.offsetHeight}px;margin:${style.marginTop} 0 ${style.marginBottom}`;
    const text = getComputedStyle(entry.box);
    element.style.fontFamily = text.fontFamily;
    element.style.fontSize = text.fontSize;
    entry.toolbar.replaceWith(entry.place);
    x.before(entry.toolbar);
    self.opened = entry;
    tab.hidden = true;
    panel.hidden = false;
  };

  // Below the admin bar, where that stays in view
  const edge = () => {
    const bar = document.getElementById("wpadminbar");
    return bar && getComputedStyle(bar).position === "fixed" ? Math.max(0, bar.getBoundingClientRect().bottom) : 0;
  };
  self.update = () => {
    const top = edge();
    self.current = tabbed.find((entry) => {
      const own = (self.opened === entry ? entry.place : entry.toolbar).getBoundingClientRect();
      return own.bottom <= top && entry.box.getBoundingClientRect().bottom > top + 60;
    }) || null;
    if (self.opened && self.opened !== self.current) close();
    element.style.top = top + "px";
    element.hidden = !self.current;
  };

  tab.addEventListener("click", () => {
    if (!self.current) return;
    open(self.current);
    x.focus({ preventScroll: true });
  });
  x.addEventListener("click", () => {
    close();
    tab.focus({ preventScroll: true });
  });
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape" || event.defaultPrevented || !self.opened) return;
    close();
    tab.focus({ preventScroll: true });
  });
  let waiting = false;
  const soon = () => {
    if (waiting) return;
    waiting = true;
    requestAnimationFrame(() => {
      waiting = false;
      self.update();
    });
  };
  window.addEventListener("scroll", soon, { passive: true });
  window.addEventListener("resize", soon);
  window.addEventListener("load", soon);
  return self;
}

// When something is changed from the tab, the line that was being read is put back where it was
function keepLine({ box, toolbar }, isOpen) {
  let reading = null;
  const remember = () => {
    reading = null;
    if (!isOpen()) return;
    const edge = toolbar.getBoundingClientRect().bottom;
    const lines = [...box.querySelectorAll("tbody tr, tbody td p, tbody td div, tbody .tagged-line")];
    const seen = lines.filter((element) => {
      const place = element.getBoundingClientRect();
      return place.height > 0 && place.bottom > edge + 4;
    });
    const element = seen.find((one) => one.getBoundingClientRect().top >= edge - 4) || seen[seen.length - 1];
    if (!element) return;
    const row = element.closest("tr");
    reading = { element, row, top: element.getBoundingClientRect().top, rowTop: row.getBoundingClientRect().top };
  };
  const putBack = () => {
    if (!reading) return;
    const { element, row, top, rowTop } = reading;
    const shown = element.isConnected && element.getBoundingClientRect().height > 0;
    const moved = shown ? element.getBoundingClientRect().top - top : row.getBoundingClientRect().top - rowTop;
    if (Math.abs(moved) > 1) window.scrollBy({ top: moved, behavior: "instant" });
  };
  const root = document.documentElement;
  ["click", "change"].forEach((type) => {
    toolbar.addEventListener(type, remember, true);
    toolbar.addEventListener(type, () => {
      if (!reading) return;
      root.style.overflowAnchor = "none"; // the browser's own way of doing this would do it twice
      putBack();
      requestAnimationFrame(() => {
        putBack();
        requestAnimationFrame(() => (root.style.overflowAnchor = ""));
      });
    });
  });
}

// ---- a note that opens beside a control
//
// It opens when the mouse rests on the control, and stays while the mouse is on the note, so that
// its text can be selected and copied. The button after the control keeps it open, also on a
// touch screen or from the keyboard. The x, Escape, or a click elsewhere closes it.

let noteCount = 0;

function addNote(control, title, text) {
  const button = document.createElement("button");
  button.type = "button";
  button.className = "toolbar-note-button";
  button.textContent = "i";
  button.setAttribute("aria-label", "About \u201C" + title + "\u201D");
  button.setAttribute("aria-expanded", "false");

  const note = document.createElement("div");
  note.className = "toolbar-note";
  note.id = "toolbar-note-" + ++noteCount;
  note.hidden = true;
  note.setAttribute("role", "note");
  button.setAttribute("aria-controls", note.id);
  const paragraph = document.createElement("p");
  // Each Hebrew word is kept apart, so that a list of them reads from left to right
  text.split(/([\u0590-\u05FF]+)/).forEach((part, i) => {
    if (i % 2 === 0) return paragraph.append(part);
    const word = document.createElement("bdi");
    word.lang = "he";
    word.dir = "rtl";
    word.textContent = part;
    paragraph.append(word);
  });
  const close = document.createElement("button");
  close.type = "button";
  close.textContent = "\u00D7";
  close.setAttribute("aria-label", "Close");
  note.append(paragraph, close);

  let kept = false;
  let timer = 0;
  const show = () => {
    clearTimeout(timer);
    if (!note.isConnected) document.body.append(note);
    if (!note.hidden) return;
    note.hidden = false;
    button.setAttribute("aria-expanded", "true");
    follow();
    window.addEventListener("scroll", follow, { passive: true });
  };
  // It stays by its control, also when that stays in view and the page moves under it
  const follow = () => {
    const place = control.getBoundingClientRect();
    const origin = note.offsetParent && note.offsetParent !== document.body ? note.offsetParent.getBoundingClientRect() : null;
    const left = Math.max(12, Math.min(place.left, document.documentElement.clientWidth - note.offsetWidth - 12));
    const base = getComputedStyle(document.body).position === "static" && !origin ? { left: -window.scrollX, top: -window.scrollY } : (origin || document.body.getBoundingClientRect());
    note.style.left = left - base.left + "px";
    note.style.top = place.bottom + 6 - base.top + "px";
  };
  const hide = () => {
    clearTimeout(timer);
    kept = false;
    window.removeEventListener("scroll", follow);
    note.hidden = true;
    button.setAttribute("aria-expanded", "false");
  };
  // Not while some of its text is being selected, or has been
  const selecting = () => {
    const selection = window.getSelection();
    return Boolean(selection && !selection.isCollapsed && note.contains(selection.anchorNode));
  };
  const later = (event) => {
    clearTimeout(timer);
    if (kept || event.buttons) return;
    timer = setTimeout(() => {
      if (!kept && !selecting()) hide();
    }, 350);
  };
  [control, note].forEach((part) => {
    part.addEventListener("pointerenter", (event) => {
      if (event.pointerType === "touch") return;
      clearTimeout(timer);
      // Not at once, or it would open whenever somebody goes to press the control
      timer = setTimeout(show, part === control ? 500 : 0);
    });
    part.addEventListener("pointerleave", later);
  });
  button.addEventListener("click", () => {
    if (kept) return hide();
    show();
    kept = true;
  });
  close.addEventListener("click", hide);
  document.addEventListener("keydown", (event) => {
    if (event.key !== "Escape" || note.hidden) return;
    event.preventDefault(); // it closes only the note, not the toolbar under it
    if (note.contains(document.activeElement)) button.focus();
    hide();
  }, true);
  document.addEventListener("pointerdown", (event) => {
    if (!note.hidden && !note.contains(event.target) && !control.contains(event.target)) hide();
  });
  control.append(button);
}

// ---- the Name in a translation, where the post marks the words for it

function markedWords(table, name) {
  const words = [...table.querySelectorAll('[data-name="' + name.marked + '"]')];
  // Of tags that also say which Hebrew word stands opposite, only the words this menu lists
  return name.hebrew ? words.filter((word) => name.hebrew[word.dataset.hebrew]) : words;
}

function collectMarked(table, name, alternate, reader, edits) {
  if (name.whole) return collectWhole(table, name, alternate, reader, edits);
  if (name.hebrew) return collectPhrases(table, name, alternate, reader, edits);
  const nodes = textNodes(table);
  const add = (node, edit) => {
    if (!edits.has(node)) edits.set(node, []);
    edits.get(node).push(edit);
  };
  markedWords(table, name).forEach((word) => {
    const own = nodes.filter((node) => word.contains(node));
    if (own.length === 0) return;
    const written = own.map((node) => reader.textOf(node)).join("");
    const put = [writeMarked(written, alternate)];
    own.forEach((node, i) => {
      add(node, [0, reader.textOf(node).length, i === 0 ? put : []]);
    });
    const block = word.closest("p, div, td, li");
    const beside = nodes.filter((node) => node.parentElement.closest("p, div, td, li") === block && !node.parentElement.closest("sup"));
    const whole = beside.map((node) => reader.textOf(node)).join("");
    const from = beside.slice(0, beside.indexOf(own[0])).reduce((sum, node) => sum + reader.textOf(node).length, 0);
    reader.placed.push({ block, whole, from, to: from + written.length, put, hebrew: "", asName: true });
    // "the Lord" becomes "YHVH", also where "the" is outside the tag
    const before = nodes[nodes.indexOf(own[0]) - 1];
    if (!before || before.parentElement.closest("p, div, td, li") !== word.closest("p, div, td, li")) return;
    const the = reader.textOf(before).match(/(?:^|[^\p{L}\p{M}])(the\s+)$/iu);
    if (the) add(before, [reader.textOf(before).length - the[1].length, reader.textOf(before).length, []]);
  });
}

// Tseva'ot follows another name. Whatever the translation has for it is replaced whole. The
// "of" before it stays after a word that needs it ("the Lord of Tsevaōt", "God of Tsevaōt")
// and goes after a name, written so in its own menu or in the post: "YHVH Tsevaōt"
function collectWhole(table, name, alternate, reader, edits) {
  const nodes = textNodes(table);
  const blockOf = (element) => element.closest("p, div, td, li");
  const add = (node, edit) => {
    if (!edits.has(node)) edits.set(node, []);
    edits.get(node).push(edit);
  };
  markedWords(table, name).forEach((word) => {
    const own = nodes.filter((node) => word.contains(node));
    if (own.length === 0) return;
    const block = blockOf(word);
    const beside = nodes.filter((node) => blockOf(node.parentElement) === block && !node.parentElement.closest("sup"));
    const whole = beside.map((node) => reader.textOf(node)).join("");
    const from = beside.slice(0, beside.indexOf(own[0])).reduce((sum, node) => sum + reader.textOf(node).length, 0);
    const written = own.map((node) => reader.textOf(node)).join("");
    const { stress } = name.hebrew[word.dataset.hebrew];
    const text =
      alternate.as === "hebrew" ? joinLetters(writeRoot(name.root, word.dataset.hebrew, { text: alternate.text })).replace(/\u2060/g, "") : alternate.text;
    const put = [writeMarked(written, { text, stress })];
    own.forEach((node, i) => add(node, [0, reader.textOf(node).length, i === 0 ? put : []]));

    const of = whole.slice(0, from).match(/[\s\u00A0]+o[\u0591-\u05BD]*f[\u0591-\u05BD]*[\s\u00A0]+$/i);
    if (of) {
      const start = from - of[0].length;
      const other = reader.placed.find((one) => one.block === block && one.from < start && one.to >= start);
      if (other && other.to > start) return; // Elohei has taken the "of" with it
      const shown = other ? other.put.map((piece) => (typeof piece === "string" ? piece : piece.content.join(""))).join("") : whole.slice(0, start);
      const last = lettersOnly(shown).trim();
      const isName = other ? other.asName && !/[e\u00E8]l[o\u014D]['\u2019]?[a\u0103]h\u02B0?$/i.test(last) : /(?:YHVH|YHWH|Ha-?shem|[A\u0102]d[o\u014D]nai|[E\u00C8]l[o\u014D]h(?:[i\u00ED]m|ei)|[\u05D0-\u05EA\u05F3\uFB4F])$/i.test(last);
      if (isName) {
        let at = 0;
        let space = [" "];
        beside.forEach((node) => {
          const a = Math.max(start, at);
          const b = Math.min(from, at + reader.textOf(node).length);
          if (a < b) {
            add(node, [a - at, b - at, space]);
            space = [];
          }
          at += reader.textOf(node).length;
        });
      }
    }
    reader.placed.push({ block, whole, from, to: from + written.length, put, hebrew: "", asName: true });
  });
}

// "Almighty God" stands for El Shadai. When both words of such a pair are written as names, they go in the order of the Hebrew
function pairNames(reader) {
  const second = /^\u05E9\u05D3\u05D9$/;
  reader.placed.forEach((one) => {
    if (!one.asName || !second.test(lettersOnly(one.hebrew)) || one.put.length !== 1) return;
    const other = reader.placed.find(
      (next) => next.asName && next.block === one.block && next.from >= one.to && /^[\s\u00A0]+$/.test(one.whole.slice(one.to, next.from))
    );
    if (!other || other.put.length !== 1 || second.test(lettersOnly(other.hebrew))) return;
    [one.put[0], other.put[0]] = [other.put[0], one.put[0]];
  });
}

// ---- phrases such as "our God" and "God of Israel", for one Hebrew word
//
// alternate.as says how: "latin" is the Hebrew word in Latin letters, "guide" follows the project's style guide (Elohim, but
// "our Elo'ah" and "Elo'ah of Jacob", and in lowercase "your elo'ah"), "hebrew" is the word itself, and "word" puts
// another word in place of "God" alone.
const adjectives = new Set(
  "almighty great mighty awesome living holy sole one true merciful gracious compassionate faithful forgiving dear blessed eternal everlasting terrifying jealous zealous vigilant majestic trustworthy beneficent good impassioned avenging long-suffering hidden ancient ancestral supreme exalted powerful loving righteous infinite any no other such single every another".split(" ")
);

// Whether a tagged word comes straight after another name, as in "YHVH God"
function followsName(word) {
  const before = word.previousSibling;
  const name = before && before.nodeType === 3 && /^[\s\u00A0]+$/.test(before.nodeValue) ? before.previousSibling : null;
  return Boolean(name && name.nodeType === 1 && name.matches(".shem-text, [data-name], .divine-referent"));
}

function collectPhrases(table, name, alternate, reader, edits) {
  const all = textNodes(table);
  const add = (node, edit) => {
    if (!edits.has(node)) edits.set(node, []);
    edits.get(node).push(edit);
  };
  markedWords(table, name).forEach((word) => {
    const hebrew = name.hebrew[word.dataset.hebrew];
    if (!hebrew) return;
    const block = word.closest("p, div, td, li");
    const nodes = all.filter((node) => node.parentElement.closest("p, div, td, li") === block && !node.parentElement.closest("sup"));
    // The text of the block, and in it that of this tag without the names in it
    let whole = "";
    let own = "";
    const starts = nodes.map((node) => {
      const at = whole.length;
      const text = reader.textOf(node);
      whole += text;
      own += node.parentElement.closest("[data-name]") === word ? text : "\u0000".repeat(text.length);
      return at;
    });
    const known = name.word.exec(own);
    const match = known || name.other.exec(own);
    if (!match) return;
    const end = match.index + match[0].length;
    const [lead, article, possessive] = name.before.exec(whole.slice(0, match.index));
    const of = name.after.exec(whole.slice(end));

    const generic = alternate.as === "guide" && (hebrew.of || hebrew.whose);
    if (alternate.as === "word" && !hebrew.elohim) return;
    // A blessing written out in Latin letters (Barukh attah ... Eloheinu melekh) stays whole
    if (alternate.as !== "hebrew" && (hebrew.of || hebrew.whose) && /^[ev]/i.test(match[0]) && !/^elo['\u2019\u02BE\u02BC]?ah/i.test(match[0])) {
      if (/(?:^|\s)(?:b['\u2019]?a?ruk?c?h\S*|at+ah?|k['\u2019]?var\S*|hodu|shema|sh['\u2019]ma)[\s,]+(?:\S+[\s,]+){0,3}$/i.test(whole.slice(0, match.index))) return;
      if (/^[\s,]+(?:mele[ck]\S*|v['\u2019]|ve?[ei]lo\S*|avo\S*|adona[iy][\s,]+e[\p{L}]*ad|ha-?\s?olam|rua\S*|she-?\S*)/iu.test(whole.slice(end))) return;
      // Len Fellman gives both: "Eloheicha your God"
      if (/^\s+\(?(?:your|our|my)\s/i.test(whole.slice(end).replace(/[\u0591-\u05BD]/g, ""))) return;
    }
    let from = match.index;
    let to = end;
    let pieces;
    const titled = alternate.as === "title" ? alternate.text : "";
    if (titled) {
      // "the Lord", "my Lord" and "O Lord" keep what stands before the word. A name
      // without any gets "the", unless it is called upon: "Adonai, open my lips"
      if (lettersOnly(match[0]).toLowerCase() === titled.toLowerCase()) return;
      const before = lettersOnly(whole.slice(0, match.index));
      const after = lettersOnly(whole.slice(end));
      const title = /^(?:lord|master|sovereign|ruler|suzerain|adon|l.rd)$/i.test(lettersOnly(match[0]));
      const called = /(?:(?:^|\s)O|\b(?:ah|you),)\s+$/i.test(before) || (/(?:^|[,.;:!?\u2014\u2013"\u201C\u2018'(\]])\s*$/.test(before) && /^\s*(?:[,.;:!?\u2014\u2013)]|(?:my|our)\s|$)/i.test(after));
      const start = /(?:^|[.!?:]["\u201D\u2019)\]]*\s+)[\s\d"\u201C\u2018'(\[]*$/.test(before);
      // "Almighty God" has its article, or none, before the adjective, and "YHVH God" is one phrase
      const last = (before.match(/([\p{L}\u2019'-]+)\s+$/u) || ["", ""])[1].toLowerCase();
      const joined = !/^\s+of\b/i.test(after) && (adjectives.has(last) || followsName(word));
      const own = hebrew.whose && !possessive ? hebrew.whose + " " : "";
      const the = lead || title || called || own || joined ? own : start ? "The " : "the ";
      pieces = [the, writeMarked(match[0], { text: titled, stress: 1 })];
    } else if (generic || alternate.as === "word") {
      // Only the word changes, and what it lacks is added
      const others = hebrew.whose && !/^(my|our)$/.test(hebrew.whose);
      const eloah = (others ? "\u00E8" : "\u00C8") + "l\u014D\u0103h\u02B0"; // \u00C8l\u014D\u0103h\u02B0
      if (!generic && lettersOnly(match[0]).toLowerCase() === alternate.text.toLowerCase()) return; // it is there already
      const stress = generic ? 2 : alternate.stress || 0;
      const put = writeMarked(match[0], { text: generic ? eloah : alternate.text, stress });
      pieces = [hebrew.whose && !possessive ? hebrew.whose + " " : "", put, hebrew.of && !of && !/^['\u2019]s/.test(whole.slice(end)) ? " of" : ""];
    } else {
      from -= lead.length;
      if (!hebrew.whose && possessive) from += lead.length; // "their" isn't in the Hebrew word
      if (article && /^a/i.test(article) && from < match.index) from += article.length + lead.slice(article.length).match(/^\s*/)[0].length;
      if (hebrew.of && of) to += of[0].length;
      const text =
        alternate.as !== "hebrew" ? hebrew.latin
        : name.root && lettersOnly(word.dataset.hebrew).startsWith(name.root.root) ? joinLetters(writeRoot(name.root, word.dataset.hebrew, { text: alternate.text })).replace(/\u2060/g, "")
        : word.dataset.hebrew;
      pieces = [writeMarked(whole.slice(from, to), { text, stress: hebrew.stress })];
    }
    // "the Lord" becomes "God", not "the God"
    if (!titled && !known && article && /^the$/i.test(lettersOnly(article)) && !hebrew.of && (generic || alternate.as === "word")) {
      from = match.index - lead.length;
      if (possessive) pieces.unshift(possessive + " ");
    }
    // "a God" becomes "an Elohim"
    if (article && /^a$/i.test(article) && !possessive && !titled && alternate.as !== "word") {
      from = match.index - lead.length;
      pieces.unshift(article + "n ");
    }
    if (article && /^an$/i.test(article) && !possessive && alternate.as === "word") {
      from = match.index - lead.length;
      pieces.unshift(article[0] + " ");
    }
    if (!word.classList.contains("divine-referent")) {
      pieces = pieces.map((piece) => (typeof piece === "string" ? piece : { ...piece, className: piece.className + " divine-referent" }));
    }
    let put = pieces.filter((piece) => piece !== "");
    reader.placed.push({ block, whole, from, to, put, hebrew: word.dataset.hebrew, asName: /^(latin|guide|hebrew)$/.test(alternate.as) });
    nodes.forEach((node, i) => {
      const a = Math.max(from, starts[i]);
      const b = Math.min(to, starts[i] + reader.textOf(node).length);
      if (a >= b) return;
      // The new word goes where the old one was, the rest is taken away
      const here = match.index >= starts[i] && match.index < starts[i] + reader.textOf(node).length;
      add(node, [a - starts[i], b - starts[i], here ? put : []]);
      if (here) put = [];
    });
  });
}

// The word with its accents, if it has any: in Hebrew letters as in the Hebrew
// text, otherwise on the same letter, or on the stressed one if the length differs
function writeMarked(written, alternate) {
  const hebrew = /[\u05D0-\u05EA\u00B7\uFB4F]/.test(alternate.text);
  const [the] = written.match(/^\s*t[\u0591-\u05BD]*h[\u0591-\u05BD]*e[\u0591-\u05BD]*\s+/i) || [""];
  let from = splitLetters(written.slice(the.length)).filter((l) => /\p{L}/u.test(l.letter));
  // The one accent of the Hebrew word can stand on "the"
  const onThe = from.every((l) => !/[\u0591-\u05AE\u05BD]/.test(l.marks)) && /[\u0591-\u05AE\u05BD]/.test(the);
  if (onThe) from = splitLetters(the).filter((l) => /\p{L}/u.test(l.letter));
  const to = splitLetters(alternate.text);
  if (!alternate.withoutTeamim) {
    const targets = to.filter((l) => /\p{L}/u.test(l.letter));
    let stressed = targets.length - 1;
    // In Latin letters, the head of the last vowel unless stress says otherwise
    if (!hebrew) stressed = Math.max(0, targets.map((l) => l.letter.normalize("NFD")[0]).join("").search(/[aeiou]+[^aeiou]*$/i));
    if (hebrew) {
      if (targets.length > 2) stressed -= 1;
      targets.forEach((l, i) => {
        if (VOWEL.test(l.marks)) stressed = i;
      });
    } else if (alternate.stress !== undefined) stressed = alternate.stress;
    from.forEach((source, i) => {
      [...source.marks].filter((c) => /[\u0591-\u05AE\u05BD]/.test(c)).forEach((mark) => {
        let place = !onThe && from.length === targets.length && alternate.stress === undefined ? i : stressed;
        if (AT_HEAD.test(mark)) place = 0;
        else if (AT_END.test(mark)) place = targets.length - 1;
        if (!targets[place].marks.includes(mark)) targets[place].marks += mark;
      });
    });
  }
  return {
    className: ("shem-written " + (hebrew ? "shem-hebrew " : "") + (alternate.className || "")).trim(),
    lang: hebrew ? "he" : "",
    content: [joinLetters(to)],
  };
}

// A phrase in shemot.json, with a star on each side of the name: "*X* Y"
function preparePhrase(phrase) {
  const words = phrase.split(" ");
  const at = words.findIndex((word) => word.startsWith("*"));
  return { before: words.slice(0, at), name: words[at].replace(/\*/g, ""), after: words.slice(at + 1) };
}

// The letters of the three words before and after a name, as far as only
// spaces, maqafs and paseqs come between
function wordsAround(whole, start, end) {
  const word = "[\u05D0-\u05EA" + MARKS + "\u05F3\u05F4]+";
  const gap = "[\\s\u05BE\u05C0|]+";
  const before = whole.slice(Math.max(0, start - 60), start).match(new RegExp("(?:" + word + gap + "){0,3}$"))[0];
  const after = whole.slice(end, end + 60).match(new RegExp("^(?:" + gap + word + "){0,3}"))[0];
  const list = (text) => lettersOnly(text).split(/[\s\u05BE\u05C0|]+/).filter(Boolean);
  return { before: list(before), after: list(after) };
}

// The name may have a prefix the phrase leaves out, other than "the", which
// makes another phrase of it; so may the first word of the phrase
function fitsPhrase(phrase, around, prefix, letters) {
  if (phrase.name !== prefix + letters && !(phrase.name === letters && !prefix.endsWith("\u05D4"))) return false;
  const before = phrase.before.length ? around.before.slice(-phrase.before.length) : [];
  return (
    before.length === phrase.before.length &&
    phrase.before.every((w, i) => before[i] === w || (i === 0 && new RegExp("^[\u05D5\u05D1\u05DB\u05DC\u05DE]{1,2}" + w + "$").test(before[i]))) &&
    phrase.after.every((w, i) => around.after[i] === w)
  );
}

// ---- names of which only the root is written another way

const LIGATURE = "\uFB4F"; // alef and lamed in one character

// The alternate in which the root of this word is written now
function rootStyle(name, written) {
  const start = lettersOnly(written);
  return [...name.alternates].sort((a, b) => b.text.length - a.text.length).find((a) => start.startsWith(a.text));
}

// The word with its root written as in the alternate. Every letter keeps its
// marks; the ligature takes those of both its letters
function writeRoot(name, written, alternate) {
  const letters = splitLetters(written);
  const now = letters.splice(0, [...rootStyle(name, written).text].length);
  let marks = now.filter((l) => l.letter !== "-").map((l) => l.marks);
  if (now[0].letter === LIGATURE) {
    // The first vowel is the alef's. A holam, and what follows it, is the lamed's
    const all = [...now[0].marks];
    let cut = all.findIndex((c, i) => c === "\u05B9" || (VOWEL.test(c) && all.slice(0, i).some((d) => VOWEL.test(d))));
    if (cut === -1) cut = all.length;
    marks = [all.slice(0, cut).join(""), all.slice(cut).join("")];
  }
  const root = splitLetters(alternate.text);
  // Two vowels under the one ligature would run into each other and be misread,
  // as in Eli, "my God". Such a word is left as it is
  const below = (marks.join("").match(/[\u05B0-\u05B8\u05BB\u05C7]/g) || []).length;
  if (root[0].letter === LIGATURE && below > 1) return splitLetters(written);
  if (root[0].letter === LIGATURE) root[0].marks = marks.join("");
  else root.filter((l) => l.letter !== "-").forEach((l, i) => (l.marks = marks[i] || ""));
  return [...root, ...letters];
}

function collectEdits(table, name, alternate, reader, edits) {
  hebrewBlocks(table).forEach((nodes, block) => {
    const published = !reader.chosen.get(name); // then the button leaves alone what is geniza-friendly as published
    const matches = findNames(name, block, nodes, reader, reader.geniza).filter((m) => !alternate.formSet.has(m.form) && !(published && isSafeForm(name, m.form)));
    let offset = 0;
    nodes.forEach((node) => {
      const length = reader.textOf(node).length;
      matches.forEach((m) => {
        // A name with a tag in the middle of it, such as the bold letter of an acrostic, is left
        // alone. For the geniza it gets its hyphens where it stands
        if (m.start < offset || m.end > offset + length) {
          if (reader.geniza) addHyphens(name, m, node, offset, length, reader, edits);
          return;
        }
        if (!edits.has(node)) edits.set(node, []);
        const written = rewriteName(name, m, alternate, reader);
        edits.get(node).push([
          m.start - offset,
          m.end - offset,
          m.either && !reader.geniza ? [eitherWay(m, node, m.start - offset, written, reader)] : written,
        ]);
      });
      offset += length;
    });
  });
}

// The hyphens of a name that runs over more than one text node, those that belong in this node
function addHyphens(name, match, node, offset, length, reader, edits) {
  const letters = splitLetters(match.written);
  const spelled = lettersOnly(match.written);
  if (/-/.test(spelled)) return;
  let after = [name.alternates.find((alternate) => alternate.genizaWay).text.indexOf("-")];
  if (!name.root) {
    if (spelled !== name.genizaLetters) return;
    after = letters.map((l, i) => i).slice(1);
  }
  after.forEach((count) => {
    const at = match.placeOf(joined(letters.slice(0, count)).length) - offset;
    if (at < 0 || at >= length) return;
    if (!edits.has(node)) edits.set(node, []);
    edits.get(node).push([at, at, ["-\u2060"]]);
  });
}

function joined(letters) {
  return letters.map((l) => l.letter + l.marks).join("");
}

// A word that some read as the Name and others don't. That is the reader's to
// decide: it stays as published until it is clicked, and can be clicked back
function eitherWay(match, node, at, written, reader) {
  if (!reader.read.has(node)) reader.read.set(node, new Set());
  const asName = reader.read.get(node);
  const press = () => {
    if (!asName.delete(at)) asName.add(at);
    reader.refresh();
    // The word has been made afresh, so give it back its place
    const rest = node.nextSibling;
    const words = rest && rest.querySelectorAll ? [...rest.querySelectorAll(".shem-either")] : [];
    const again = words.find((word) => word.dataset.at === String(at));
    if (again) again.focus({ preventScroll: true });
  };
  return {
    className: "shem-either",
    content: asName.has(at) ? written : [match.written],
    title: "Read as " + match.either.readings + ". Click to change how it is written.",
    pressed: asName.has(at),
    at,
    press,
  };
}

// One name, written another way, with its accents carried over: a list of
// strings and styled pieces
function rewriteName(name, match, alternate, reader) {
  const styled = (text) => (alternate.className ? { className: alternate.className, content: [text] } : text);

  if (name.root) return [styled(joinLetters(writeRoot(name, match.written, alternate)))];
  if (match.kept) return [joinLetters(splitLetters(match.written).flatMap((l, i) => (i ? [{ letter: "-", marks: "" }, l] : [l])))];

  const qere = name.readAs.get(match.form);
  if (qere) {
    // As written, then as read. The accents belong to the word that is read
    const qetiv = joinLetters(splitLetters(alternate.qetiv || alternate.text));
    let read = joinLetters(carryAccents(match.written, qere));
    // If the word that is read is itself a name with its own menu, it follows that
    reader.names.forEach((other) => {
      const chosen = wayToWrite(other, reader);
      if (chosen && !other.marked && other.root && other.wordSet.has(lettersOnly(read))) read = joinLetters(writeRoot(other, read, chosen));
    });
    return [{ className: "qetiv", content: ["[", styled(qetiv), "]"] }, " " + read];
  }

  let text = alternate.text;
  // After "la-", "ba-", "va-" and "ka-" the first letter is silent
  if (alternate.afterPatah) {
    const last = splitLetters(match.prefix.replace("\u05BE", "")).pop();
    if (last && !match.prefix.endsWith("\u05BE") && (last.marks.includes("\u05B7") || (!/[\u05B0-\u05BB\u05C7]/.test(last.marks) && /[\u05DC\u05D1\u05DB\u05D5]/.test(last.letter)))) {
      text = alternate.afterPatah;
    }
  }

  const letters = alternate.withoutTeamim ? splitLetters(text) : carryAccents(match.written, text);
  return [styled(joinLetters(letters))];
}

// An invisible joiner after a hyphen keeps the name on one line
function joinLetters(letters) {
  return letters.map((l) => l.letter + l.marks + (l.letter === "-" ? "\u2060" : "")).join("");
}

const VOWEL = /[\u05B0-\u05BB\u05C7]/;

function carryAccents(written, text) {
  const isLetter = (l) => /[\u05D0-\u05EA]/.test(l.letter);
  const from = splitLetters(written).filter(isLetter);
  const to = splitLetters(text);
  const targets = to.filter(isLetter);
  const last = targets.length - 1;
  // The stressed syllable is the last one. Its vowel is under the last letter
  // that has any; without vowels, it is the next to last letter of the name
  // (the vav), or the last if there are only two
  let stressed = targets.length > 2 ? last - 1 : last;
  targets.forEach((l, i) => {
    if (VOWEL.test(l.marks)) stressed = i;
  });

  from.forEach((source, i) => {
    [...source.marks].filter((c) => /[\u0591-\u05AE\u05BD]/.test(c)).forEach((mark) => {
      let place;
      if (AT_HEAD.test(mark)) place = 0;
      else if (AT_END.test(mark)) place = last;
      else if (from.length === targets.length) place = i;
      else if (from.length === 1) place = stressed;
      else if (i >= from.length / 2) place = stressed;
      else place = 0;
      // The same accent written twice in a word: once at its head or end, once
      // on the stressed syllable. On a single letter, once is enough
      if (targets[place].marks.includes(mark)) place = place === stressed ? 0 : stressed;
      if (targets[place].marks.includes(mark)) return;
      targets[place].marks += mark;
    });
  });
  return to;
}

// A table must always have at least one visible column. If exactly one
// checkbox is currently checked, disable it so it can't be unchecked --
// the person has to restore another column's visibility first. Every
// other checkbox stays (or becomes) enabled.
function updateLastVisibleGuard(checkboxes) {
  const checkedCount = checkboxes.filter((cb) => cb.checked).length;
  checkboxes.forEach((cb) => {
    const mustStayVisible = checkedCount === 1 && cb.checked;
    cb.disabled = mustStayVisible;
    cb.title = mustStayVisible ? "At least one column must stay visible" : "";
  });
}

// Reorder the toolbar's <span> checkboxes to match the table's current
// left-to-right header order, without touching checkbox state.
function syncToolbarOrder(table, toolbar) {
  const currentOrder = Array.from(table.querySelectorAll("thead th")).map(
    (th) => th.dataset.colKey
  );
  const after = toolbar.querySelector(".line-number-toggle");

  currentOrder.forEach((key) => {
    const span = toolbar.querySelector('span[data-col-key="' + key + '"]');
    if (span) after.before(span);
  });
}

// Build the ".column-labels" block above a table's <tbody>, used by
// stacked view (see the header comment above). One label per header
// column, aligned left/right to match that header's own text alignment.
// (Migrated from autotagger.js, unchanged.)
function buildColumnLabels(table, headerCells, tbody) {
  const labelContainer = document.createElement("div");
  labelContainer.classList.add("column-labels");
  table.insertBefore(labelContainer, tbody);

  headerCells.forEach((headerCell, index) => {
    const headerText = headerCell.textContent.trim();
    const textAlign =
      headerCell.style.textAlign || window.getComputedStyle(headerCell).textAlign;

    // Check if this is a "Contribute a translation" header
    const link = headerCell.querySelector("a");
    const isTranslationLink = link && link.href.includes("/translate/");

    if (isTranslationLink) {
      // Intentionally left blank: no label for this column.
    } else {
      let label = `${headerText}`;

      // Add a line break after each label, except the last one
      if (index < headerCells.length - 1) {
        label += "<br />";
      }

      const alignClass = textAlign === "right" ? "align-right" : "align-left";
      labelContainer.innerHTML += `<div class="${alignClass}"><span>${label}</span></div>`;
    }
  });
}

// Wire up a page-wide "toggle every table into stacked view" button, if
// the page has an element with id="stack-toggle-all".
// (Migrated from autotagger.js, unchanged.)
function setupGlobalStackToggle() {
  const globalToggle = document.getElementById("stack-toggle-all");
  if (!globalToggle) return;

  globalToggle.addEventListener("click", () => {
    document.querySelectorAll(".toggleable-table").forEach((table) => {
      table.classList.toggle("stack-view");
    });
  });
}