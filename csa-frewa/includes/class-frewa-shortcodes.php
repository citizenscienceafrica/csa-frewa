<?php
/**
 * Shortcodes: [frewa_form], [frewa_map], [frewa_records], [frewa_stats], [frewa_latest].
 *
 * @package CSA_FreWA
 */

defined( 'ABSPATH' ) || exit;

class FreWA_Shortcodes {

	protected static $config_printed = false;

	/** Whether the language switcher has been printed on this page. */
	protected static $switcher_printed = false;

	public static function init() {
		// Registered on init: block themes render shortcodes before wp_enqueue_scripts fires.
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_shortcode( 'frewa_form', array( __CLASS__, 'form' ) );
		add_shortcode( 'frewa_map', array( __CLASS__, 'map' ) );
		add_shortcode( 'frewa_records', array( __CLASS__, 'records' ) );
		add_shortcode( 'frewa_stats', array( __CLASS__, 'stats' ) );
		add_shortcode( 'frewa_latest', array( __CLASS__, 'latest' ) );
		add_shortcode( 'frewa_language', array( __CLASS__, 'language' ) );
	}

	public static function register_assets() {
		$v   = FREWA_VERSION;
		$url = FREWA_URL . 'assets/';
		wp_register_style( 'frewa-leaflet', $url . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'frewa-leaflet', $url . 'vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_register_style( 'frewa', $url . 'css/frewa.css', array(), $v );
		wp_register_script( 'frewa-common', $url . 'js/frewa-common.js', array(), $v, true );
		wp_register_script( 'frewa-map', $url . 'js/frewa-map.js', array( 'frewa-common', 'frewa-leaflet' ), $v, true );
		wp_register_script( 'frewa-form', $url . 'js/frewa-form.js', array( 'frewa-common', 'frewa-leaflet' ), $v, true );
		wp_register_script( 'frewa-records', $url . 'js/frewa-records.js', array( 'frewa-common' ), $v, true );
		wp_register_script( 'frewa-lang', $url . 'js/frewa-lang.js', array( 'frewa-common' ), $v, true );
		wp_register_script( 'frewa-stats', $url . 'js/frewa-stats.js', array( 'frewa-common' ), $v, true );
	}

	/**
	 * Configuration shared by all front-end scripts.
	 */
	protected static function config() {
		$s      = frewa_settings();
		$fields = array();
		foreach ( frewa_fields() as $key => $f ) {
			$fields[ $key ] = array(
				'label'   => $f['label'],
				'type'    => $f['type'],
				'options' => $f['options'] ?? null,
				'unit'    => $f['unit'] ?? null,
			);
		}
		return array(
			'rest'       => esc_url_raw( rest_url( FreWA_REST::NS . '/' ) ),
			'lang'       => frewa_current_lang(),
			'langPicked' => isset( $_GET['frewa_lang'] ), // phpcs:ignore WordPress.Security.NonceVerification
			'fields'     => $fields,
			'moderation' => $s['moderation'],
			'bbox'       => array_map( 'floatval', $s['bbox'] ),
			'center'     => array_map( 'floatval', $s['map_center'] ),
			'zoom'       => (int) $s['map_zoom'],
			'licence'    => $s['licence'],
			'leafletImg' => FREWA_URL . 'assets/vendor/leaflet/images/',
			// One-hue ordinal blue ramp by phosphate class, light to dark.
			'ramp'       => array(
				'lt0.02'    => '#c9ddf7',
				'0.02-0.05' => '#86b6ef',
				'0.05-0.1'  => '#4f95e3',
				'0.1-0.2'   => '#2a78d6',
				'0.2-0.5'   => '#1d5fb0',
				'0.5-1'     => '#104281',
				'gt1'       => '#0a2b57',
			),
			'i18n'       => array(
				'noData'          => __( 'No observations yet.', 'csa-frewa' ),
				'loadError'       => __( 'Observations could not be loaded. Check your connection and reload the page.', 'csa-frewa' ),
				'phosphate'       => __( 'Phosphate (PO4-P), mg/l', 'csa-frewa' ),
				'notMeasured'     => __( 'not measured', 'csa-frewa' ),
				'pendingBadge'    => __( 'Unverified', 'csa-frewa' ),
				'viewRecord'      => __( 'Details', 'csa-frewa' ),
				'tilesOffline'    => __( 'The base map could not load. Points are shown without it.', 'csa-frewa' ),
				'saved'           => __( 'Saved on this device.', 'csa-frewa' ),
				'queued'          => __( 'Waiting to upload', 'csa-frewa' ),
				'uploading'       => __( 'Uploading…', 'csa-frewa' ),
				'uploaded'        => __( 'Uploaded, awaiting review', 'csa-frewa' ),
				'uploadedOpen'    => __( 'Uploaded', 'csa-frewa' ),
				'validated'       => __( 'Validated, on the map', 'csa-frewa' ),
				'rejected'        => __( 'Not accepted by the reviewer', 'csa-frewa' ),
				'failed'          => __( 'Needs correcting', 'csa-frewa' ),
				'offline'         => __( 'You are offline. Observations will upload when the connection returns and this page is open.', 'csa-frewa' ),
				'online'          => __( 'Online', 'csa-frewa' ),
				'locating'        => __( 'Finding your location…', 'csa-frewa' ),
				'locateFailed'    => __( 'Location not available. Pick the point on the map or type the coordinates.', 'csa-frewa' ),
				'accuracy'        => __( 'Accuracy about %s m', 'csa-frewa' ),
				'fixErrors'       => __( 'Please correct the highlighted answers.', 'csa-frewa' ),
				'confirmDelete'   => __( 'Remove this observation from this device? If it has been uploaded and is still pending, it will also be deleted from the platform.', 'csa-frewa' ),
				'remove'          => __( 'Remove', 'csa-frewa' ),
				'correct'         => __( 'Correct', 'csa-frewa' ),
				'noneOnDevice'    => __( 'No observations saved on this device yet.', 'csa-frewa' ),
				'storageMissing'  => __( 'This browser cannot store observations offline. Submit while connected.', 'csa-frewa' ),
				'records'         => __( '%s records', 'csa-frewa' ),
				'prev'            => __( 'Previous', 'csa-frewa' ),
				'next'            => __( 'Next', 'csa-frewa' ),
				'page'            => __( 'Page %1$s of %2$s', 'csa-frewa' ),
				'never'           => __( 'none yet', 'csa-frewa' ),
				'photo'           => __( 'Photo', 'csa-frewa' ),
				'outsideArea'     => __( 'This point is outside the area the platform covers.', 'csa-frewa' ),
			),
		);
	}

	protected static function enqueue( array $scripts, $leaflet = false ) {
		wp_enqueue_style( 'frewa' );
		if ( $leaflet ) {
			wp_enqueue_style( 'frewa-leaflet' );
		}
		if ( ! self::$config_printed ) {
			wp_add_inline_script( 'frewa-common', 'window.FreWA = ' . wp_json_encode( self::config() ) . ';', 'before' );
			self::$config_printed = true;
		}
		$scripts[] = 'frewa-lang';
		foreach ( $scripts as $s ) {
			wp_enqueue_script( $s );
		}
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Mark a block with its language and, on the first FreWA block of the page, put the
	 * language switcher above it.
	 */
	protected static function wrap( $html ) {
		$html = preg_replace( '/<(div|section) class="frewa /', '<$1 lang="' . esc_attr( frewa_current_lang() ) . '" class="frewa ', $html, 1 );
		if ( ! self::$switcher_printed && apply_filters( 'frewa_auto_language_switcher', true ) ) {
			$html = self::language() . $html;
		}
		return $html;
	}

	/**
	 * [frewa_language]: English / Français / Ikirundi links for FreWA's own text.
	 */
	public static function language() {
		if ( self::$switcher_printed ) {
			return '';
		}
		self::$switcher_printed = true;
		self::enqueue( array() );
		$current = frewa_current_lang();
		$names   = array(
			'en' => 'English',
			'fr' => 'Français',
			'rn' => 'Ikirundi',
		);
		$out = '<nav class="frewa frewa-lang" aria-label="' . esc_attr__( 'Language', 'csa-frewa' ) . '"><ul>';
		foreach ( $names as $code => $name ) {
			$url  = add_query_arg( 'frewa_lang', $code );
			$attr = $code === $current ? ' aria-current="true"' : '';
			$out .= '<li><a href="' . esc_url( $url ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '" data-frewa-lang="' . esc_attr( $code ) . '"' . $attr . '>' . esc_html( $name ) . '</a></li>';
		}
		$out .= '</ul></nav>';
		return $out;
	}

	public static function map( $atts ) {
		$atts = shortcode_atts(
			array(
				'height' => 520,
				'legend' => 'yes',
			),
			$atts,
			'frewa_map'
		);
		self::enqueue( array( 'frewa-map' ), true );
		$h = max( 240, min( 1200, (int) $atts['height'] ) );
		return self::wrap( sprintf(
			'<div class="frewa frewa-map-wrap"><div class="frewa-map" data-legend="%1$s" style="height:%2$dpx" role="region" aria-label="%3$s"></div><p class="frewa-map-note" hidden></p></div>',
			esc_attr( 'no' === $atts['legend'] ? 'no' : 'yes' ),
			$h,
			esc_attr__( 'Map of freshwater observations', 'csa-frewa' )
		) );
	}

	public static function stats() {
		self::enqueue( array( 'frewa-stats' ) );
		$s = FreWA_DB::stats( frewa_public_statuses() );
		ob_start();
		?>
		<div class="frewa frewa-stats" aria-live="polite">
			<div class="frewa-stat"><span class="frewa-stat-n" data-stat="observations"><?php echo esc_html( number_format_i18n( $s['observations'] ) ); ?></span><span class="frewa-stat-l"><?php esc_html_e( 'observations', 'csa-frewa' ); ?></span></div>
			<div class="frewa-stat"><span class="frewa-stat-n" data-stat="sites"><?php echo esc_html( number_format_i18n( $s['sites'] ) ); ?></span><span class="frewa-stat-l"><?php esc_html_e( 'sites', 'csa-frewa' ); ?></span></div>
			<div class="frewa-stat"><span class="frewa-stat-n" data-stat="participants"><?php echo esc_html( number_format_i18n( $s['participants'] ) ); ?></span><span class="frewa-stat-l"><?php esc_html_e( 'participations', 'csa-frewa' ); ?></span></div>
			<div class="frewa-stat"><span class="frewa-stat-n" data-stat="last_date"><?php echo esc_html( $s['last_date'] ? date_i18n( 'j M Y', strtotime( $s['last_date'] ) ) : __( 'none yet', 'csa-frewa' ) ); ?></span><span class="frewa-stat-l"><?php esc_html_e( 'latest observation', 'csa-frewa' ); ?></span></div>
		</div>
		<?php
		return self::wrap( ob_get_clean() );
	}

	public static function latest( $atts ) {
		$atts = shortcode_atts( array( 'count' => 3 ), $atts, 'frewa_latest' );
		self::enqueue( array( 'frewa-stats' ) );
		return self::wrap( sprintf( '<div class="frewa frewa-latest" data-count="%d"></div>', max( 1, min( 12, (int) $atts['count'] ) ) ) );
	}

	public static function records( $atts ) {
		$atts = shortcode_atts( array( 'per_page' => 25 ), $atts, 'frewa_records' );
		self::enqueue( array( 'frewa-records' ) );
		$fields = frewa_fields();
		ob_start();
		?>
		<div class="frewa frewa-records" data-per-page="<?php echo esc_attr( max( 5, min( 200, (int) $atts['per_page'] ) ) ); ?>">
			<form class="frewa-filters" role="search">
				<label><span><?php esc_html_e( 'Search', 'csa-frewa' ); ?></span><input type="search" name="search" placeholder="<?php esc_attr_e( 'Site, group or notes', 'csa-frewa' ); ?>"></label>
				<label><span><?php esc_html_e( 'Water body', 'csa-frewa' ); ?></span>
					<select name="water_body"><option value=""><?php esc_html_e( 'All', 'csa-frewa' ); ?></option>
					<?php foreach ( $fields['water_body']['options'] as $k => $l ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option>
					<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'From', 'csa-frewa' ); ?></span><input type="date" name="from"></label>
				<label><span><?php esc_html_e( 'To', 'csa-frewa' ); ?></span><input type="date" name="to"></label>
				<a class="frewa-button frewa-button-secondary frewa-csv" href="<?php echo esc_url( rest_url( FreWA_REST::NS . '/export' ) ); ?>"><?php esc_html_e( 'Download CSV', 'csa-frewa' ); ?></a>
			</form>
			<p class="frewa-records-count" aria-live="polite"></p>
			<div class="frewa-table-wrap" tabindex="0">
				<table class="frewa-table">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Date', 'csa-frewa' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Site', 'csa-frewa' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Nitrate, mg/l', 'csa-frewa' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Phosphate, mg/l', 'csa-frewa' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Details', 'csa-frewa' ); ?></span></th>
					</tr></thead>
					<tbody></tbody>
				</table>
			</div>
			<nav class="frewa-pager" aria-label="<?php esc_attr_e( 'Records pages', 'csa-frewa' ); ?>"></nav>
			<p class="frewa-licence"><?php echo esc_html( sprintf( /* translators: %s: licence */ __( 'Records are published under %s. Please cite Citizen Science Africa when you reuse them.', 'csa-frewa' ), frewa_settings()['licence'] ) ); ?></p>
		</div>
		<?php
		return self::wrap( ob_get_clean() );
	}

	/* ------------------------------------------------------------------ */

	public static function form() {
		self::enqueue( array( 'frewa-form' ), true );
		ob_start();
		?>
		<div class="frewa frewa-form-wrap">
			<div class="frewa-connection" aria-live="polite"></div>
			<form class="frewa-form" novalidate>
				<?php foreach ( frewa_schema() as $group ) : ?>
					<fieldset class="frewa-group frewa-group-<?php echo esc_attr( $group['id'] ); ?>">
						<legend><?php echo esc_html( $group['title'] ); ?></legend>
						<?php if ( ! empty( $group['intro'] ) ) : ?>
							<p class="frewa-intro"><?php echo esc_html( $group['intro'] ); ?></p>
						<?php endif; ?>
						<?php if ( 'location' === $group['id'] ) : ?>
							<div class="frewa-locate">
								<button type="button" class="frewa-button frewa-locate-btn"><?php esc_html_e( 'Use my current location', 'csa-frewa' ); ?></button>
								<span class="frewa-locate-status" aria-live="polite"></span>
							</div>
							<div class="frewa-pick-map" role="application" aria-label="<?php esc_attr_e( 'Tap the map to set the location', 'csa-frewa' ); ?>"></div>
							<p class="frewa-help"><?php esc_html_e( 'Or tap the map to place the point. You can drag the marker.', 'csa-frewa' ); ?></p>
						<?php endif; ?>
						<?php
						foreach ( $group['fields'] as $f ) {
							self::field( $f );
						}
						?>
					</fieldset>
				<?php endforeach; ?>
				<div class="frewa-hp" aria-hidden="true"><label><?php esc_html_e( 'Leave this empty', 'csa-frewa' ); ?><input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
				<p class="frewa-safeguard"><?php esc_html_e( 'Stay safe at the water: work in pairs, keep away from steep or slippery banks and fast water, and wash your hands after sampling.', 'csa-frewa' ); ?></p>
				<p class="frewa-form-error" role="alert" hidden></p>
				<button type="submit" class="frewa-button frewa-submit"><?php esc_html_e( 'Save observation', 'csa-frewa' ); ?></button>
				<p class="frewa-help"><?php echo esc_html( 'moderated' === frewa_settings()['moderation'] ? __( 'Observations are saved on your phone first and uploaded when you are online. A CSA reviewer checks each one before it appears on the public map.', 'csa-frewa' ) : __( 'Observations are saved on your phone first and uploaded when you are online. They appear on the public map at once, marked "Unverified" until a CSA reviewer has checked them.', 'csa-frewa' ) ); ?></p>
			</form>
			<section class="frewa-outbox" aria-labelledby="frewa-outbox-h">
				<h3 id="frewa-outbox-h"><?php esc_html_e( 'Observations on this device', 'csa-frewa' ); ?></h3>
				<ul class="frewa-outbox-list"></ul>
				<button type="button" class="frewa-button frewa-button-secondary frewa-sync-now"><?php esc_html_e( 'Upload now', 'csa-frewa' ); ?></button>
			</section>
		</div>
		<?php
		return self::wrap( ob_get_clean() );
	}

	protected static function field( array $f ) {
		$key  = $f['key'];
		$id   = 'frewa-f-' . $key;
		$req  = ! empty( $f['required'] );
		$star = $req ? ' <span class="frewa-req" aria-hidden="true">*</span>' : '';
		$help = ! empty( $f['help'] ) ? '<span class="frewa-help" id="' . esc_attr( $id ) . '-help">' . esc_html( $f['help'] ) . '</span>' : '';
		$desc = ! empty( $f['help'] ) ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
		$reqa = $req ? ' required aria-required="true"' : '';

		$options = $f['options'] ?? array();
		if ( isset( $f['classes'] ) ) {
			$options = array();
			foreach ( $f['classes'] as $code => $c ) {
				$options[ $code ] = $c[2];
			}
		}

		$cond = '';
		if ( ! empty( $f['shown_when'] ) ) {
			$cond = ' data-shown-when="' . esc_attr( $f['shown_when'][0] ) . '" data-shown-value="' . esc_attr( $f['shown_when'][1] ) . '" hidden';
		}
		echo '<div class="frewa-field frewa-field-' . esc_attr( $f['type'] ) . '" data-key="' . esc_attr( $key ) . '"' . $cond . '>'; // phpcs:ignore WordPress.Security.EscapeOutput

		switch ( $f['type'] ) {
			case 'radio':
				echo '<fieldset class="frewa-radios"><legend>' . esc_html( $f['label'] ) . $star . '</legend>' . $help; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $options as $val => $label ) {
					printf(
						'<label class="frewa-radio"><input type="radio" name="%1$s" value="%2$s"%3$s> <span>%4$s</span></label>',
						esc_attr( $key ),
						esc_attr( $val ),
						$reqa, // phpcs:ignore WordPress.Security.EscapeOutput
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'select':
				printf( '<label for="%1$s">%2$s%3$s</label>%4$s', esc_attr( $id ), esc_html( $f['label'] ), $star, $help ); // phpcs:ignore WordPress.Security.EscapeOutput
				printf( '<select id="%1$s" name="%2$s"%3$s%4$s><option value="">%5$s</option>', esc_attr( $id ), esc_attr( $key ), $reqa, $desc, esc_html__( 'Choose…', 'csa-frewa' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $options as $val => $label ) {
					printf( '<option value="%1$s">%2$s</option>', esc_attr( $val ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'textarea':
				printf( '<label for="%1$s">%2$s%3$s</label>%4$s', esc_attr( $id ), esc_html( $f['label'] ), $star, $help ); // phpcs:ignore WordPress.Security.EscapeOutput
				printf( '<textarea id="%1$s" name="%2$s" rows="4" maxlength="%3$d"%4$s%5$s></textarea>', esc_attr( $id ), esc_attr( $key ), (int) ( $f['maxlength'] ?? 1000 ), $reqa, $desc ); // phpcs:ignore WordPress.Security.EscapeOutput
				break;

			case 'photo':
				printf( '<label for="%1$s">%2$s</label>%3$s', esc_attr( $id ), esc_html( $f['label'] ), $help ); // phpcs:ignore WordPress.Security.EscapeOutput
				printf( '<input type="file" id="%1$s" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment"%2$s>', esc_attr( $id ), $desc ); // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<div class="frewa-photo-preview" hidden><img alt=""><button type="button" class="frewa-button frewa-button-secondary frewa-photo-clear">' . esc_html__( 'Remove photo', 'csa-frewa' ) . '</button></div>';
				break;

			default:
				$type  = in_array( $f['type'], array( 'number', 'date', 'time' ), true ) ? $f['type'] : 'text';
				$extra = '';
				foreach ( array( 'min', 'max', 'step', 'maxlength' ) as $a ) {
					if ( isset( $f[ $a ] ) ) {
						$extra .= ' ' . $a . '="' . esc_attr( $f[ $a ] ) . '"';
					}
				}
				// iOS decimal keypads have no minus sign, so negative-capable fields keep the default keyboard.
				if ( 'number' === $type && isset( $f['min'] ) && $f['min'] >= 0 ) {
					$extra .= ' inputmode="' . ( 1 === ( $f['step'] ?? null ) ? 'numeric' : 'decimal' ) . '"';
				}
				printf( '<label for="%1$s">%2$s%3$s</label>%4$s', esc_attr( $id ), esc_html( $f['label'] ), $star, $help ); // phpcs:ignore WordPress.Security.EscapeOutput
				printf( '<input type="%1$s" id="%2$s" name="%3$s"%4$s%5$s%6$s>', esc_attr( $type ), esc_attr( $id ), esc_attr( $key ), $extra, $reqa, $desc ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<span class="frewa-error" role="status"></span>';
		echo '</div>';
	}
}
