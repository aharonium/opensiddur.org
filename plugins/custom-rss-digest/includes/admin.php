<?php
/**
 * Settings → Weekly Digest: the settings, a preview of the digest as the
 * email will show it, and a download of the feed file.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', function () {
    add_options_page( 'Weekly Digest', 'Weekly Digest', 'manage_options', 'custom-rss-digest', 'crd_admin_page' );
} );

add_action( 'admin_init', function () {
    register_setting( 'crd_settings_group', 'crd_settings', array(
        'type'              => 'array',
        'sanitize_callback' => 'crd_sanitize_settings',
        'default'           => crd_defaults(),
    ) );
} );

function crd_sanitize_settings( $in ) {
    $d   = crd_defaults();
    $in  = is_array( $in ) ? wp_unslash( $in ) : array();
    $out = array();

    $out['cutoff_day']  = min( 6, max( 0, (int) ( $in['cutoff_day'] ?? $d['cutoff_day'] ) ) );
    $out['cutoff_time'] = preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', trim( $in['cutoff_time'] ?? '' ) ) ? trim( $in['cutoff_time'] ) : $d['cutoff_time'];
    $out['timezone']    = in_array( $in['timezone'] ?? '', timezone_identifiers_list(), true ) ? $in['timezone'] : $d['timezone'];
    $out['days']        = min( 31, max( 1, (int) ( $in['days'] ?? $d['days'] ) ) );
    $out['order']       = ( $in['order'] ?? '' ) === 'oldest' ? 'oldest' : 'newest';
    $out['feed_title']  = sanitize_text_field( $in['feed_title'] ?? $d['feed_title'] );
    $out['feed_url']    = esc_url_raw( trim( $in['feed_url'] ?? '' ) );
    $out['excerpt_words'] = min( 200, max( 5, (int) ( $in['excerpt_words'] ?? $d['excerpt_words'] ) ) );
    $out['excerpt_full']  = empty( $in['excerpt_full'] ) ? 0 : 1;
    $out['link_color']    = sanitize_hex_color( $in['link_color'] ?? '' ) ?: $d['link_color'];
    $out['thumb_size']  = in_array( $in['thumb_size'] ?? '', get_intermediate_image_sizes(), true ) || ( $in['thumb_size'] ?? '' ) === 'full' ? $in['thumb_size'] : $d['thumb_size'];
    $out['thumb_px']    = min( 300, max( 40, (int) ( $in['thumb_px'] ?? $d['thumb_px'] ) ) );
    $out['desc_title']  = empty( $in['desc_title'] ) ? 0 : 1;
    $out['heading_on']  = empty( $in['heading_on'] ) ? 0 : 1;
    $out['fallback_image'] = esc_url_raw( trim( $in['fallback_image'] ?? '' ) );
    $out['prev_mode']      = in_array( $in['prev_mode'] ?? '', array( 'off', 'once', 'always' ), true ) ? $in['prev_mode'] : 'off';
    $out['prev_once_end']  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $in['prev_once_end'] ?? '' ) ? $in['prev_once_end'] : '';
    $out['prev_title']     = sanitize_text_field( $in['prev_title'] ?? $d['prev_title'] );
    $out['upcoming_on']    = empty( $in['upcoming_on'] ) ? 0 : 1;
    $out['upcoming_days']  = min( 60, max( 1, (int) ( $in['upcoming_days'] ?? $d['upcoming_days'] ) ) );
    $out['upcoming_pos']   = ( $in['upcoming_pos'] ?? '' ) === 'first' ? 'first' : 'last';
    $out['upcoming_title'] = sanitize_text_field( $in['upcoming_title'] ?? $d['upcoming_title'] );
    $out['civil_months']   = sanitize_textarea_field( $in['civil_months'] ?? '' );
    $out['jewish_months']  = sanitize_textarea_field( $in['jewish_months'] ?? '' );
    $out['islamic_months'] = sanitize_textarea_field( $in['islamic_months'] ?? '' );
    return $out;
}

/** Download of the feed for the week shown in the preview. */
add_action( 'admin_post_crd_download', function () {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( 'Not allowed.' );
    }
    check_admin_referer( 'crd_download' );
    $end   = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : null;
    $build = crd_build_feed( $end ?: null );
    nocache_headers();
    header( 'Content-Type: application/rss+xml; charset=UTF-8' );
    header( 'Content-Disposition: attachment; filename="weekly-digest.xml"' );
    echo $build['xml']; // phpcs:ignore WordPress.Security.EscapeOutput -- a complete XML document built from escaped parts
    exit;
} );

function crd_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $s    = crd_settings();
    $end  = isset( $_GET['end'] ) ? sanitize_text_field( wp_unslash( $_GET['end'] ) ) : '';
    $days = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
    $name = 'crd_settings';

    $unknown = array();
    crd_all_month_rules( $s, $unknown );
    ?>
    <div class="wrap">
        <h1>Weekly Digest</h1>
        <p>The weekly digest feed lists the resources published in the past week, each with its featured image beside its title and excerpt.
        Every Friday morning <code>scripts/sync-weekly-digest-to-github.sh</code> writes it to the repository's <code>feeds/weekly-digest.xml</code>
        on GitHub, where the RSS-to-email service reads it. This page sets what goes into it and shows a preview.</p>

        <?php if ( $unknown ) : ?>
            <div class="notice notice-warning"><p>These lines were not understood (an unknown month, or something other than a category ID, a post, or a note after #); unknown months are ignored, and the rest of a line is read as far as it can be:
                <?php echo implode( ', ', array_map( function ( $l ) { return '<code>' . esc_html( $l ) . '</code>'; }, array_unique( $unknown ) ) ); ?></p></div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'crd_settings_group' ); ?>
            <h2>The week</h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Each week ends</th><td>
                    <select name="<?php echo $name; ?>[cutoff_day]">
                        <?php foreach ( $days as $i => $day ) : ?>
                            <option value="<?php echo $i; ?>" <?php selected( (int) $s['cutoff_day'], $i ); ?>><?php echo esc_html( $day ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    at <input type="text" name="<?php echo $name; ?>[cutoff_time]" value="<?php echo esc_attr( $s['cutoff_time'] ); ?>" size="5"> (24-hour)
                    in <input type="text" name="<?php echo $name; ?>[timezone]" value="<?php echo esc_attr( $s['timezone'] ); ?>" size="20">
                    <p class="description">The digest takes the latest such moment before it is built, and the days before it. Set it a little before the Friday cron job
                    runs (07:47 UTC: 2:47 am New York time in winter, 3:47 am in summer), which is before the email goes out at 5 am. A post published between the cutoff and the email goes into next week's digest.</p>
                </td></tr>
                <tr><th scope="row">Days in a digest</th><td><input type="number" min="1" max="31" name="<?php echo $name; ?>[days]" value="<?php echo (int) $s['days']; ?>"></td></tr>
                <tr><th scope="row">Order</th><td>
                    <label><input type="radio" name="<?php echo $name; ?>[order]" value="newest" <?php checked( $s['order'], 'newest' ); ?>> Newest first (like the site's feed)</label><br>
                    <label><input type="radio" name="<?php echo $name; ?>[order]" value="oldest" <?php checked( $s['order'], 'oldest' ); ?>> Oldest first</label>
                </td></tr>
            </table>

            <h2>The feed</h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Feed title</th><td><input type="text" class="regular-text" name="<?php echo $name; ?>[feed_title]" value="<?php echo esc_attr( $s['feed_title'] ); ?>"></td></tr>
                <tr><th scope="row">Feed address</th><td><input type="url" class="large-text" name="<?php echo $name; ?>[feed_url]" value="<?php echo esc_attr( $s['feed_url'] ); ?>">
                    <p class="description">Where the feed is published (the address the email service reads), written into the feed as its own address.</p></td></tr>
                <tr><th scope="row">Excerpts</th><td>
                    <label><input type="checkbox" name="<?php echo $name; ?>[excerpt_full]" value="1" <?php checked( ! empty( $s['excerpt_full'] ) ); ?>>
                    Show hand-written excerpts in full, with their italics and bold</label><br>
                    Otherwise, take the start of the post's text, up to <input type="number" min="5" max="200" name="<?php echo $name; ?>[excerpt_words]" value="<?php echo (int) $s['excerpt_words']; ?>"> words
                    <p class="description">With the box unticked, hand-written excerpts are cut to that length too.</p></td></tr>
                <tr><th scope="row">Link colour</th><td><input type="text" name="<?php echo $name; ?>[link_color]" value="<?php echo esc_attr( $s['link_color'] ); ?>" size="8">
                    <p class="description">For links inside the descriptions, e.g. <code>#2980b9</code>, the blue of the email template's titles.</p></td></tr>
                <tr><th scope="row">Thumbnails</th><td>
                    Image size <select name="<?php echo $name; ?>[thumb_size]">
                        <?php foreach ( array_merge( get_intermediate_image_sizes(), array( 'full' ) ) as $size ) : ?>
                            <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $s['thumb_size'], $size ); ?>><?php echo esc_html( $size ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    shown <input type="number" min="40" max="300" name="<?php echo $name; ?>[thumb_px]" value="<?php echo (int) $s['thumb_px']; ?>"> pixels wide
                    <p class="description">The height follows the image's own proportions.</p>
                    <p><label>Image for posts without a featured image (leave empty for none):<br>
                        <input type="url" class="large-text" name="<?php echo $name; ?>[fallback_image]" value="<?php echo esc_attr( $s['fallback_image'] ); ?>"></label></p>
                </td></tr>
                <tr><th scope="row">Dates heading</th><td><label><input type="checkbox" name="<?php echo $name; ?>[heading_on]" value="1" <?php checked( ! empty( $s['heading_on'] ) ); ?>>
                    Begin with an item giving the digest's dates, e.g. "18–25 December 2026 | 8–15 Tevet 5787"</label>
                    <p class="description">Its title links to the month's date page; below it, a line with the week's number of resources links each month's date page.</p></td></tr>
                <tr><th scope="row">Titles</th><td><label><input type="checkbox" name="<?php echo $name; ?>[desc_title]" value="1" <?php checked( ! empty( $s['desc_title'] ) ); ?>>
                    Put each title inside its description, beside the thumbnail</label>
                    <p class="description">Leave this off when the email template shows <code>$[RI:TITLE]$</code> itself, as the Open Siddur template does, or each title appears twice.
                    Turn it on for a template whose item loop has only <code>$[RI:DESCRIPTION]$</code>.</p></td></tr>
            </table>

            <h2>Last week</h2>
            <?php
            $next_end = crd_window( null, $s )['end']->modify( '+' . max( 1, (int) $s['days'] ) . ' days' )->format( 'Y-m-d' );
            $once_end = $s['prev_once_end'] ?: $next_end;
            ?>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Resources from last week</th><td>
                    <label><input type="radio" name="<?php echo $name; ?>[prev_mode]" value="off" <?php checked( $s['prev_mode'], 'off' ); ?>> Off</label><br>
                    <label><input type="radio" name="<?php echo $name; ?>[prev_mode]" value="once" <?php checked( $s['prev_mode'], 'once' ); ?>> Only in the digest for the week ending</label>
                    <input type="date" name="<?php echo $name; ?>[prev_once_end]" value="<?php echo esc_attr( $once_end ); ?>"> (e.g. after a week's email wasn't sent)<br>
                    <label><input type="radio" name="<?php echo $name; ?>[prev_mode]" value="always" <?php checked( $s['prev_mode'], 'always' ); ?>> Every week</label>
                    <p class="description">Adds one item after the week's resources listing the week before's, each with a small thumbnail, its title and contributors.
                    With "only", it appears in that one digest and in no other. A week with no new resources but this item still gets an email.</p>
                    <p><label>Item title (<code>%s</code> becomes the date that week ended, e.g. "Resources from the week ending %s"):<br>
                        <input type="text" class="regular-text" name="<?php echo $name; ?>[prev_title]" value="<?php echo esc_attr( $s['prev_title'] ); ?>"></label></p>
                </td></tr>
            </table>

            <h2>Coming up</h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Months ahead</th><td>
                    <label><input type="checkbox" name="<?php echo $name; ?>[upcoming_on]" value="1" <?php checked( ! empty( $s['upcoming_on'] ) ); ?>>
                    Add an item with links for the coming</label>
                    <input type="number" min="1" max="60" name="<?php echo $name; ?>[upcoming_days]" value="<?php echo (int) $s['upcoming_days']; ?>"> days,
                    <select name="<?php echo $name; ?>[upcoming_pos]">
                        <option value="last" <?php selected( $s['upcoming_pos'], 'last' ); ?>>after</option>
                        <option value="first" <?php selected( $s['upcoming_pos'], 'first' ); ?>>before</option>
                    </select> the week's resources.
                    <p class="description">Counted from the day the week ends. A Jewish or Islamic date is taken by its civil date (the evening it begins counts as the day before).
                    The email service may sort items by date, which puts this one first whatever is chosen here.</p>
                    <p><label>Item title (<code>%s</code> becomes the months, e.g. "Tevet 5787 and January 2027"):<br>
                        <input type="text" class="regular-text" name="<?php echo $name; ?>[upcoming_title]" value="<?php echo esc_attr( $s['upcoming_title'] ); ?>"></label></p>
                </td></tr>
                <tr><th scope="row">What to link, by month</th><td>
                    <p class="description">One line per month, or per part of a month: the month's name, optionally a day or days, a colon, and what to link, in order, separated by commas.
                    A number is a category ID; <code>p</code> and a number, or a link ending in <code>?p=</code> and a number, is a post. Anything after <code>#</code> is a note.</p>
                    <pre style="margin:.5em 0;">Nissan: 1216, 409, 1078
Tishrei 1-10: 5090, 406                       # the Days of Awe
Tevet 13: https://opensiddur.org/?p=31723     # Megillat Lincoln
December 24: 6788, 4637</pre>
                    <p class="description">A line with days applies only when one of those days falls in the days ahead; a line without, whenever any day of the month does.
                    In a leap year Adar II uses Adar's lines unless it has its own. Categories with no published posts are skipped.</p>
                    <div style="display:flex;gap:2em;flex-wrap:wrap;margin-top:.5em;">
                        <label>Jewish months<br><textarea name="<?php echo $name; ?>[jewish_months]" rows="24" cols="60" style="font-family:monospace;"><?php echo esc_textarea( $s['jewish_months'] ); ?></textarea></label>
                        <label>Civil months<br><textarea name="<?php echo $name; ?>[civil_months]" rows="24" cols="60" style="font-family:monospace;"><?php echo esc_textarea( $s['civil_months'] ); ?></textarea></label>
                        <label>Islamic months (Umm al-Qura)<br><textarea name="<?php echo $name; ?>[islamic_months]" rows="4" cols="60" style="font-family:monospace;"><?php echo esc_textarea( $s['islamic_months'] ); ?></textarea></label>
                    </div>
                </td></tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <hr>
        <?php crd_admin_preview( $end ); ?>
    </div>
    <?php
}

function crd_admin_preview( $end ) {
    $build  = crd_build_feed( $end ?: null );
    $w      = $build['window'];
    $months = array();
    foreach ( crd_months_ahead( $w['end']->format( 'Y-m-d' ), crd_settings()['upcoming_days'] ) as $m ) {
        $months[] = $m['name'] . ' ' . $m['year'];
    }
    $download = wp_nonce_url( add_query_arg( array( 'action' => 'crd_download', 'end' => $end ), admin_url( 'admin-post.php' ) ), 'crd_download' );
    ?>
    <h2>Preview</h2>
    <form method="get" style="margin-bottom:1em;">
        <input type="hidden" name="page" value="custom-rss-digest">
        Week ending <input type="date" name="end" value="<?php echo esc_attr( $end ?: $w['end']->format( 'Y-m-d' ) ); ?>">
        <?php submit_button( 'Show', 'secondary', '', false ); ?>
        <?php if ( $end ) : ?><a href="<?php echo esc_url( admin_url( 'options-general.php?page=custom-rss-digest' ) ); ?>">latest week</a><?php endif; ?>
    </form>
    <p><strong><?php echo (int) $build['count']; ?></strong> resource<?php echo 1 === $build['count'] ? '' : 's'; ?> published from
        <?php echo esc_html( $w['start']->format( 'l j F Y, g:i a' ) ); ?> to <?php echo esc_html( $w['end']->format( 'l j F Y, g:i a T' ) ); ?>.
        <a class="button" href="<?php echo esc_url( $download ); ?>">Download this week's weekly-digest.xml</a></p>
    <p>Months ahead: <?php echo esc_html( implode( ', ', $months ) ); ?></p>
    <?php if ( ! $build['items'] ) : ?>
        <p><em>No resources this week, so the feed has no items and no email goes out.</em></p>
    <?php endif; ?>
    <div style="max-width:600px;background:#fff;border:1px solid #ccd0d4;padding:20px;">
        <?php foreach ( $build['items'] as $it ) : ?>
            <div style="padding:12px 0;border-bottom:1px solid #eee;">
                <?php if ( empty( crd_settings()['desc_title'] ) ) : // as the email template shows $[RI:TITLE]$ ?>
                    <p style="margin:0 0 8px 0;font:bold 14pt/18pt Arial,Helvetica,sans-serif;"><a href="<?php echo esc_url( $it['link'] ); ?>" style="color:#2980b9;text-decoration:none;"><?php echo esc_html( $it['title'] ); ?></a></p>
                <?php endif; ?>
                <?php echo $it['html']; // phpcs:ignore -- built from escaped parts ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}
