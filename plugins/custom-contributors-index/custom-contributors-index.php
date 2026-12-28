<?php
/*
Plugin Name: Custom Contributors Index
Description: Display an alphabetical index of contributors and authors using data from contributors_by_id.json. Shortcode: [custom_contributors_index]
Version: 1.3
Author: Aharon Varady 
Requires Plugins: opensiddur-site
*/

if (!defined('ABSPATH')) {
    exit;
}

define('CCI_VERSION', '1.3');

/** The tabs, in order. A tab nobody belongs to isn't shown. */
function cci_tabs() {
    return [
        'living'        => 'Living',
        'deceased'      => 'Deceased',
        'translators'   => 'Translators',
        'organizations' => 'Organizations &amp; Publications',
    ];
}

/** A name in plain Latin letters where possible: "Ḥassine" becomes "Hassine". */
function cci_plain_letters($name) {
    $name = html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (class_exists('Normalizer')) {
        $split = Normalizer::normalize($name, Normalizer::FORM_D);
        if (is_string($split)) {
            $name = $split;
        }
    }
    // Letters that don't come apart, or that the server couldn't take apart
    $name = strtr($name, [
        'Ḥ' => 'H', 'ḥ' => 'h', 'Ḳ' => 'K', 'ḳ' => 'k', 'Ṣ' => 'S', 'ṣ' => 's', 'Ṭ' => 'T', 'ṭ' => 't',
        'Ẓ' => 'Z', 'ẓ' => 'z', 'Š' => 'S', 'š' => 's', 'Ž' => 'Z', 'ž' => 'z', 'Č' => 'C', 'č' => 'c',
        'Ǧ' => 'G', 'ǧ' => 'g', 'Ł' => 'L', 'ł' => 'l', 'Ø' => 'O', 'ø' => 'o', 'Æ' => 'Ae', 'æ' => 'ae',
        'Œ' => 'Oe', 'œ' => 'oe', 'ß' => 'ss', 'ı' => 'i', 'ɐ' => 'a',
    ]);
    $plain = preg_replace('/\p{M}+/u', '', $name);
    return null === $plain ? $name : $plain;
}

/**
 * Where a contributor goes in the alphabet: by last name, starting from its
 * first Latin letter; failing that, by display name. Empty if neither has one.
 */
function cci_sort_key($user) {
    foreach (['last_name', 'display_name'] as $field) {
        $name = cci_plain_letters($user[$field] ?? '');
        if (preg_match('/[A-Za-z].*/s', $name, $found)) {
            return strtolower($found[0] . ' ' . cci_plain_letters($user['first_name'] ?? ''));
        }
    }
    return '';
}

/** Styles and script. Printed with the index, so only its page has them. */
function cci_print_assets() {
    ?>
<style>
.contributors-index .tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
.contributors-index .tab-button {
    padding: 10px 20px;
    cursor: pointer;
    color: #222;
    background: #F4E1C6;
    border: 2px solid #ccc;
    border-bottom: none;
    border-radius: 8px 8px 0 0;
    font-weight: bold;
}
.contributors-index .tab-button.active { background: #e0c095; }
.contributors-index .alphabet-filter { margin: 20px 0; display: flex; flex-wrap: wrap; gap: 8px; }
.contributors-index .alphabet-filter button {
    color: #222;
    background-color: #ddd;
    border: none;
    padding: 5px 10px;
    cursor: pointer;
    font-weight: bold;
    border-radius: 4px;
}
.contributors-index .alphabet-filter button.active { background-color: #bbb; }
.contributors-index .alphabet-filter button:disabled { opacity: 0.4; cursor: default; }
.contributors-index .contributor-entry {
    display: none; /* the script shows the chosen letter */
    align-items: flex-start;
    border-bottom: 1px solid #ccc;
    padding: 15px 0;
}
.contributors-index .contributor-entry.is-shown { display: flex; }
.contributors-index .contributor-avatar {
    width: 96px;
    height: 96px;
    border-radius: 8px;
    object-fit: cover;
    margin-right: 20px;
}
.contributors-index .contributor-details { flex: 1; }
.contributors-index .contributor-name { font-size: 18px; font-weight: bold; }
.contributors-index .contributor-name a { text-decoration: none; }
.contributors-index .sibling-links { margin-top: 5px; }
.contributors-index .contributor-bio { margin-top: 10px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.contributors-index').forEach(function (index) {
        var entries = Array.from(index.querySelectorAll('.contributor-entry'));
        var tabs = Array.from(index.querySelectorAll('.tab-button'));
        var letters = Array.from(index.querySelectorAll('.alphabet-filter button'));
        var tab = tabs.length ? tabs[0].dataset.tab : '';
        var letter = 'A';

        function mark(button, isActive) {
            button.classList.toggle('active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        }

        function show() {
            var inTab = entries.filter(function (entry) {
                return entry.dataset.tabs.split(' ').indexOf(tab) !== -1;
            });
            var used = {};
            inTab.forEach(function (entry) { used[entry.dataset.letter] = true; });

            letters.forEach(function (button) { button.disabled = !used[button.dataset.letter]; });
            if (!used[letter]) {
                var first = letters.find(function (button) { return !button.disabled; });
                letter = first ? first.dataset.letter : letter;
            }

            entries.forEach(function (entry) { entry.classList.remove('is-shown'); });
            inTab.forEach(function (entry) {
                entry.classList.toggle('is-shown', entry.dataset.letter === letter);
            });
            tabs.forEach(function (button) { mark(button, button.dataset.tab === tab); });
            letters.forEach(function (button) { mark(button, button.dataset.letter === letter); });
        }

        tabs.forEach(function (button) {
            button.addEventListener('click', function () { tab = button.dataset.tab; show(); });
        });
        letters.forEach(function (button) {
            button.addEventListener('click', function () { letter = button.dataset.letter; show(); });
        });
        show();
    });
});
</script>
    <?php
}

/** One entry per person or organization, whose accounts may include several roles. */
function cci_collect_entries($contributors_by_id) {
    $entries = [];
    $done = [];

    foreach ($contributors_by_id as $user_id => $user) {
        if (isset($done[$user_id])) {
            continue;
        }

        // This account and the others with the same name, e.g. "(translation)"
        $accounts = [];
        foreach (array_merge([$user_id], $user['sibling_ids'] ?? []) as $id) {
            $done[$id] = true;
            if (isset($contributors_by_id[$id]) && (int) ($contributors_by_id[$id]['post_count'] ?? 0) > 0) {
                $accounts[] = $contributors_by_id[$id];
            }
        }
        if (!$accounts) {
            continue;
        }

        // The account for original works leads, if there is one
        usort($accounts, function ($a, $b) {
            return [null !== $a['role_label'], (string) $a['role_label']] <=> [null !== $b['role_label'], (string) $b['role_label']];
        });
        $main = $accounts[0];

        $tabs = [];
        $is_organization = in_array('organization', array_column($accounts, 'type'), true);
        if ($is_organization) {
            $tabs[] = 'organizations';
        } else {
            $tabs[] = ('active' === $main['status']) ? 'living' : 'deceased';
        }
        foreach ($accounts as $account) {
            if (false !== stripos((string) $account['role_label'], 'translat')) {
                $tabs[] = 'translators';
                break;
            }
        }

        $key = cci_sort_key($main);
        $entries[] = [
            'main'     => $main,
            'accounts' => $accounts,
            'tabs'     => $tabs,
            'key'      => $key,
            'letter'   => '' === $key ? 'Other' : strtoupper($key[0]),
        ];
    }

    usort($entries, function ($a, $b) {
        return [$a['key'], $a['main']['display_name']] <=> [$b['key'], $b['main']['display_name']];
    });

    return $entries;
}

function cci_profile_link($account) {
    return home_url('/profile/' . $account['author_slug']);
}

function cci_print_entry($entry) {
    $main = $entry['main'];
    $accounts = $entry['accounts'];
    $name = esc_html(trim($main['first_name'] . ' ' . $main['last_name']));

    echo '<div class="contributor-entry" data-letter="' . esc_attr($entry['letter']) . '" data-tabs="' . esc_attr(implode(' ', $entry['tabs'])) . '">';
    echo '<img class="contributor-avatar" src="' . esc_url($main['avatar_url']) . '" alt="" loading="lazy">';
    echo '<div class="contributor-details">';

    echo '<div class="contributor-name">';
    if (1 === count($accounts)) {
        echo '<a href="' . esc_url(cci_profile_link($main)) . '">' . $name . '</a>';
        if (null !== $main['role_label']) {
            echo ' <span class="sibling-links">(' . esc_html($main['role_label']) . ')</span>';
        }
    } else {
        echo $name . ' <span class="sibling-links">';
        foreach ($accounts as $account) {
            $label = null === $account['role_label'] ? 'original works' : $account['role_label'];
            echo ' [<a href="' . esc_url(cci_profile_link($account)) . '">' . esc_html($label) . '</a>]';
        }
        echo '</span>';
    }
    echo '</div>';

    if (!empty($main['description'])) {
        echo '<div class="contributor-bio">' . $main['description'] . '</div>'; // HTML is allowed in biographies
    }

    echo '</div></div>';
}

function cci_render_contributors_index() {
    // The finished index is saved. opensiddur-site clears it whenever
    // contributors_by_id.json changes; the first line is the plugin's version,
    // so an update clears it too.
    $cache_key = 'cci_rendered_index_html';
    $stamp = '<!-- Contributors Index ' . CCI_VERSION . " -->\n";
    $cached_html = get_transient($cache_key);
    if (is_string($cached_html) && 0 === strpos($cached_html, $stamp)) {
        return $cached_html;
    }

    $json_path = wp_upload_dir()['basedir'] . '/contributors_by_id.json';
    if (!file_exists($json_path)) {
        return '<p>Error: contributors_by_id.json not found.</p>';
    }

    $contributors_by_id = json_decode(file_get_contents($json_path), true);
    if (!$contributors_by_id) {
        return '<p>Error decoding contributors_by_id.json.</p>';
    }

    $entries = cci_collect_entries($contributors_by_id);
    $sizes = array_count_values(array_merge(...array_column($entries, 'tabs')));

    // Start capturing only here, after every early return above: a capture left
    // open is printed on its own, which once broke the page's JSON backup.
    ob_start();
    cci_print_assets();

    echo '<div class="contributors-index">';

    echo '<div class="tabs">';
    foreach (cci_tabs() as $tab => $label) {
        if (!empty($sizes[$tab])) {
            echo '<button type="button" class="tab-button" data-tab="' . esc_attr($tab) . '">' . $label . ' (' . (int) $sizes[$tab] . ')</button>';
        }
    }
    echo '</div>';

    // "Other" appears only while some name has no Latin letters at all
    $letters = range('A', 'Z');
    if (in_array('Other', array_column($entries, 'letter'), true)) {
        $letters[] = 'Other';
    }
    echo '<div class="alphabet-filter">';
    foreach ($letters as $letter) {
        echo '<button type="button" data-letter="' . $letter . '">' . $letter . '</button>';
    }
    echo '</div>';

    foreach ($entries as $entry) {
        cci_print_entry($entry);
    }

    echo '</div>';

    $output = $stamp . ob_get_clean();
    set_transient($cache_key, $output, 12 * HOUR_IN_SECONDS);
    return $output;
}
add_shortcode('custom_contributors_index', 'cci_render_contributors_index');
