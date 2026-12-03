<?php
/**
 * 404 Log admin view
 *
 * @package  WordPressTools
 */

namespace WordPressTools\NotFound;

use WordPressTools\Singleton;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists logged 404s below the 404 Monitoring settings tab.
 */
class NotFoundAdmin {

	use Singleton;

	/**
	 * Settings tab key this view renders on.
	 *
	 * @var string
	 */
	const TAB = '404s';

	/**
	 * Selectable periods, in days.
	 *
	 * @var int[]
	 */
	const PERIODS = [ 1, 7, 30 ];

	/**
	 * Default period, in days.
	 *
	 * @var int
	 */
	const DEFAULT_PERIOD = 7;

	/**
	 * Max URLs to list.
	 *
	 * @var int
	 */
	const LIMIT = 100;

	/**
	 * Setup module
	 */
	public function setup() {
		add_action( 'wpt_settings_after_form', [ $this, 'render' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'network_admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Enqueue styles on the 404 Monitoring tab.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'wpt-829-settings-' . self::TAB ) ) {
			return;
		}

		$file = 'assets/css/settings-404-log.css';

		wp_enqueue_style(
			'wpt-settings-404-log',
			WPT_PLUGIN_URL . $file,
			[],
			file_exists( WPT_PLUGIN_DIR . $file ) ? filemtime( WPT_PLUGIN_DIR . $file ) : WPT_VERSION
		);
	}

	/**
	 * Selected period from the query string.
	 *
	 * @return int Days.
	 */
	private function get_days() {
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : self::DEFAULT_PERIOD; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $days, self::PERIODS, true ) ? $days : self::DEFAULT_PERIOD;
	}

	/**
	 * Sites that can be picked in the network view.
	 *
	 * @return \WP_Site[]
	 */
	private function get_network_sites() {
		return get_sites(
			[
				'number'   => 0,
				'archived' => 0,
				'deleted'  => 0,
				'spam'     => 0,
			]
		);
	}

	/**
	 * Selected site in the network view, falling back to the main site.
	 *
	 * @param \WP_Site[] $sites Selectable sites.
	 * @return int Site ID.
	 */
	private function get_site_id( $sites ) {
		$site_id = isset( $_GET['site'] ) ? absint( $_GET['site'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		foreach ( $sites as $site ) {
			if ( (int) $site->blog_id === $site_id ) {
				return $site_id;
			}
		}

		return get_main_site_id();
	}

	/**
	 * URL of this tab with the given filters.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	private function get_url( $args ) {
		return add_query_arg(
			array_merge( [ 'page' => 'wpt-829-settings-' . self::TAB ], $args ),
			self_admin_url( 'admin.php' )
		);
	}

	/**
	 * Shorten long paths for display; logged paths run up to 2,048 characters.
	 *
	 * @param string $text Text to shorten.
	 * @return string
	 */
	private function shorten( $text ) {
		return mb_strlen( $text ) > 120 ? mb_substr( $text, 0, 120 ) . '…' : $text;
	}

	/**
	 * Render the logged 404s under the 404 Monitoring tab.
	 *
	 * @param string $tab Current settings tab.
	 */
	public function render( $tab ) {
		if ( self::TAB !== $tab ) {
			return;
		}

		$days    = $this->get_days();
		$network = WPT_IS_NETWORK && is_multisite();
		$sites   = $network ? $this->get_network_sites() : [];
		$site_id = $network ? $this->get_site_id( $sites ) : get_current_blog_id();
		$filters = $network ? [ 'site' => $site_id ] : [];
		$labels  = [
			1  => __( 'Today', 'wordpress-tools' ),
			7  => __( 'Last 7 days', 'wordpress-tools' ),
			30 => __( 'Last 30 days', 'wordpress-tools' ),
		];
		?>
		<h2><?php esc_html_e( 'Logged 404s', 'wordpress-tools' ); ?></h2>

		<?php if ( ! NotFoundLog::is_enabled() ) : ?>
			<p class="description"><?php esc_html_e( '404 monitoring is turned off, so new 404s aren\'t being logged.', 'wordpress-tools' ); ?></p>
		<?php endif; ?>

		<?php if ( $network ) : ?>
			<form method="get" action="<?php echo esc_url( self_admin_url( 'admin.php' ) ); ?>" class="wpt-404-site">
				<input type="hidden" name="page" value="<?php echo esc_attr( 'wpt-829-settings-' . self::TAB ); ?>" />
				<input type="hidden" name="days" value="<?php echo esc_attr( $days ); ?>" />
				<label for="wpt-404-site"><?php esc_html_e( 'Site', 'wordpress-tools' ); ?></label>
				<select id="wpt-404-site" name="site">
					<?php foreach ( $sites as $site ) : ?>
						<option value="<?php echo esc_attr( $site->blog_id ); ?>"<?php selected( (int) $site->blog_id, $site_id ); ?>><?php echo esc_html( untrailingslashit( $site->domain . $site->path ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Show', 'wordpress-tools' ), 'secondary', '', false ); ?>
			</form>
		<?php endif; ?>

		<ul class="subsubsub">
			<?php foreach ( $labels as $period => $label ) : ?>
				<li>
					<a
						href="<?php echo esc_url( $this->get_url( array_merge( $filters, [ 'days' => $period ] ) ) ); ?>"
						<?php echo $period === $days ? 'class="current" aria-current="page"' : ''; ?>
					><?php echo esc_html( $label ); ?></a><?php echo 30 !== $period ? ' |' : ''; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<br class="clear" />

		<?php
		// Dates, URLs and referrer types all belong to the selected site.
		$switched = $network && get_current_blog_id() !== $site_id;

		if ( $switched ) {
			switch_to_blog( $site_id );
		}

		$this->render_report( NotFoundLog::instance()->get_recent_report( $days, self::LIMIT ) );

		if ( $switched ) {
			restore_current_blog();
		}
	}

	/**
	 * Render the summary and table for one site's report.
	 *
	 * @param array $report From NotFoundLog::get_recent_report().
	 */
	private function render_report( $report ) {
		$date_format = get_option( 'date_format' );
		$time_format = get_option( 'time_format' );

		if ( empty( $report['urls'] ) ) {
			echo '<p>' . esc_html__( 'No 404s logged in this period.', 'wordpress-tools' ) . '</p>';
			return;
		}

		$urls = sprintf(
			/* translators: %s: number of URLs */
			_n( '%s URL', '%s URLs', $report['total_urls'], 'wordpress-tools' ),
			number_format_i18n( $report['total_urls'] )
		);

		$visits = sprintf(
			/* translators: %s: number of visits */
			_n( '%s visit', '%s visits', $report['total_hits'], 'wordpress-tools' ),
			number_format_i18n( $report['total_hits'] )
		);
		?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of URLs, 2: start date, 3: number of visits */
					__( '%1$s returned a 404 (page not found) error since %2$s, across %3$s.', 'wordpress-tools' ),
					$urls,
					mysql2date( $date_format, $report['from'] ),
					$visits
				)
			);
			?>
		</p>

		<table class="widefat striped wpt-404-log">
			<thead>
				<tr>
					<th scope="col" class="column-url"><?php esc_html_e( 'URL', 'wordpress-tools' ); ?></th>
					<th scope="col" class="column-hits"><?php esc_html_e( 'Hits', 'wordpress-tools' ); ?></th>
					<th scope="col" class="column-referrer"><?php esc_html_e( 'Linked From', 'wordpress-tools' ); ?></th>
					<th scope="col" class="column-date"><?php esc_html_e( 'First Seen', 'wordpress-tools' ); ?></th>
					<th scope="col" class="column-date"><?php esc_html_e( 'Last Seen', 'wordpress-tools' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $report['urls'] as $row ) : ?>
					<tr>
						<td class="column-url">
							<?php $display_path = NotFoundDigest::get_display_path( $row['path'] ); ?>
							<a href="<?php echo esc_url( $row['url'] ); ?>" title="<?php echo esc_attr( $display_path ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $this->shorten( $display_path ) ); ?></a>
						</td>
						<td class="column-hits"><?php echo esc_html( number_format_i18n( $row['hits'] ) ); ?></td>
						<td class="column-referrer">
							<?php if ( 'none' === $row['referrer_type'] ) : ?>
								<span aria-hidden="true">—</span>
								<span class="screen-reader-text"><?php esc_html_e( 'No referrer', 'wordpress-tools' ); ?></span>
							<?php else : ?>
								<a href="<?php echo esc_url( $row['referrer'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $this->shorten( NotFoundDigest::get_referrer_label( $row ) ) ); ?></a>
								<br />
								<span class="description">
									<?php
									echo 'internal' === $row['referrer_type']
										? esc_html__( 'Broken link on this site', 'wordpress-tools' )
										: esc_html__( 'External site', 'wordpress-tools' );
									?>
								</span>
							<?php endif; ?>
						</td>
						<td class="column-date"><?php echo esc_html( mysql2date( $date_format, $row['first_seen'] ) ); ?></td>
						<td class="column-date"><?php echo esc_html( get_date_from_gmt( $row['last_seen'], $date_format . ' ' . $time_format ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $report['total_urls'] > count( $report['urls'] ) ) : ?>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of URLs shown, 2: total URLs */
						__( 'Showing the %1$s most-visited of %2$s URLs.', 'wordpress-tools' ),
						number_format_i18n( count( $report['urls'] ) ),
						number_format_i18n( $report['total_urls'] )
					)
				);
				?>
			</p>
		<?php endif; ?>
		<?php
	}
}
