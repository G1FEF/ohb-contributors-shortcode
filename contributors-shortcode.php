<?php
/**
 * Plugin Name: OHB Contributors Shortcode
 * Plugin URI: https://github.com/G1FEF/ohb-contributors-shortcode
 * Update URI: https://github.com/G1FEF/ohb-contributors-shortcode
 * Description: Fetches contributor data from GitHub API and displays the data using shortcodes.
 * Version: 1.3.2
 * Requires at least: 7.1
 * Tested up to: 7.1
 * Requires PHP: 8.0
 * Author: G1FEF
 * License: GPLv2+
 * Text Domain: contributors-shortcode
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
	exit;
}

(require __DIR__ . '/github-updates.php')(__FILE__);

final class GitHub_Contributors_Shortcode {
	private const CACHE_TTL = 30 * MINUTE_IN_SECONDS;
	private const OPTION_KEY = 'contributors_shortcodes';
	private const MENU_SLUG = 'contributors-shortcodes';
	private const NONCE_ACTION_SAVE = 'contributors_save_shortcode';
	private const NONCE_ACTION_DELETE = 'contributors_delete_shortcode';
	private const NONCE_ACTION_EDIT = 'contributors_edit_shortcode';
	private const NONCE_ACTION_NOTICE = 'contributors_admin_notice';
	private const NONCE_ACTION_RESYNC = 'contributors_resync_shortcodes';

	public function __construct() {
		add_action('init', array($this, 'register_shortcodes'));
		add_action('wp_enqueue_scripts', array($this, 'register_css'));
		add_action('admin_menu', array($this, 'register_admin_menu'));
		add_action('admin_post_github_contributors_save', array($this, 'handle_save_shortcode'));
		add_action('admin_post_github_contributors_delete', array($this, 'handle_delete_shortcode'));
		add_action('admin_post_github_contributors_resync', array($this, 'handle_resync_shortcodes'));
	}

	public function register_shortcodes() {
		foreach ($this->get_shortcode_entries() as $entry) {
			add_shortcode($entry['shortcode'], array($this, 'render_shortcode'));
		}
	}

	public function register_css() {
		wp_register_style(
			'contributors-shortcode',
			plugin_dir_url(__FILE__) . 'contributors-shortcode.css',
			array(),
			'1.3.2'
		);
	}

	public function register_admin_menu() {
		add_menu_page(
			__('Contributor Shortcodes', 'contributors-shortcode'),
			__('Contributor Shortcodes', 'contributors-shortcode'),
			'manage_options',
			self::MENU_SLUG,
			array($this, 'render_admin_page'),
			'dashicons-shortcode',
			58
		);
	}

	public function render_shortcode($atts = array(), $content = null, $tag = '') {
		wp_enqueue_style('contributors-shortcode');

		$entry = $this->get_shortcode_entry($tag);

		if (null === $entry) {
			return $this->render_message(
				__('This contributor shortcode is not configured correctly.', 'contributors-shortcode')
			);
		}

		$transient_key = $this->get_transient_key($entry['shortcode']);
		$contributors = get_transient($transient_key);

		if (false === $contributors) {
			$contributors = $this->fetch_contributors($entry['urls'], $transient_key);
		}

		if (is_wp_error($contributors)) {
			return $this->render_message(
				__('Unable to load contributor data right now. Please try again later.', 'contributors-shortcode')
			);
		}

		if (empty($contributors)) {
			return $this->render_message(
				__('No contributors were returned by the configured repositories.', 'contributors-shortcode')
			);
		}

		$repo_count = count($entry['urls']);
		$eyebrow = sprintf(
			/* translators: %d is the number of configured GitHub repositories. */
			_n('%d GitHub repository', '%d GitHub repositories', $repo_count, 'contributors-shortcode'),
			$repo_count
		);

		ob_start();
		?>
		<section class="github-contributors" aria-label="<?php echo esc_attr($entry['title']); ?>">
			<div class="github-contributors__header">
				<p class="github-contributors__eyebrow"><?php echo esc_html($eyebrow); ?></p>
				<h2 class="github-contributors__title"><?php echo esc_html($entry['title']); ?></h2>
				<p class="github-contributors__intro">
					<?php esc_html_e('Live contributor data from the GitHub API, merged across the selected repositories and refreshed automatically every 30 minutes.', 'contributors-shortcode'); ?>
				</p>
			</div>
			<div class="github-contributors__grid">
				<?php foreach ($contributors as $contributor) : ?>
					<article class="github-contributors__card">
						<div class="github-contributors__avatar-wrap">
								<?php if (!empty($contributor['avatar_url'])) : ?>
										<img
											class="github-contributors__avatar"
											src="<?php echo esc_url($contributor['avatar_url']); ?>"
											<?php /* translators: %s is the contributor login name. */ ?>
											alt="<?php echo esc_attr(sprintf(__('%s avatar', 'contributors-shortcode'), $contributor['login'])); ?>"
											loading="lazy"
										/>
							<?php else : ?>
								<div class="github-contributors__avatar github-contributors__avatar--placeholder" aria-hidden="true">
									<?php echo esc_html(strtoupper(substr($contributor['login'], 0, 1))); ?>
								</div>
							<?php endif; ?>
						</div>
						<div class="github-contributors__content">
							<h3 class="github-contributors__name"><?php echo esc_html($contributor['login']); ?></h3>
							<p class="github-contributors__meta">
								<span class="github-contributors__count"><?php echo esc_html(number_format_i18n($contributor['contributions'])); ?></span>
								<?php esc_html_e('contributions', 'contributors-shortcode'); ?>
							</p>
							<?php if (!empty($contributor['html_url'])) : ?>
								<a class="github-contributors__link" href="<?php echo esc_url($contributor['html_url']); ?>" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e('View Profile', 'contributors-shortcode'); ?>
								</a>
							<?php endif; ?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>
		<?php

		return (string) ob_get_clean();
	}

	public function render_admin_page() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to access this page.', 'contributors-shortcode'));
		}

		$entries = $this->get_shortcode_entries();
		$edit_shortcode = '';
		if (isset($_GET['edit_shortcode'])) {
			check_admin_referer(self::NONCE_ACTION_EDIT);
			$edit_shortcode = sanitize_key(wp_unslash($_GET['edit_shortcode']));
		}
		$editing_entry = $edit_shortcode ? $this->get_shortcode_entry($edit_shortcode) : null;
		?>
		<div class="wrap">
			<h1><?php esc_html_e('Contributor Shortcodes', 'contributors-shortcode'); ?></h1>
			<?php $this->render_admin_notice(); ?>
			<div class="github-contributors-admin">
				<div class="github-contributors-admin__panel">
					<h2><?php echo $editing_entry ? esc_html__('Edit Shortcode', 'contributors-shortcode') : esc_html__('Add Shortcode', 'contributors-shortcode'); ?></h2>
					<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
						<input type="hidden" name="action" value="github_contributors_save" />
						<?php wp_nonce_field(self::NONCE_ACTION_SAVE); ?>
						<?php if ($editing_entry) : ?>
							<input type="hidden" name="original_shortcode" value="<?php echo esc_attr($editing_entry['shortcode']); ?>" />
						<?php endif; ?>
						<table class="form-table" role="presentation">
							<tbody>
								<tr>
									<th scope="row">
										<label for="github-shortcode-name"><?php esc_html_e('Shortcode', 'contributors-shortcode'); ?></label>
									</th>
									<td>
										<input
											name="shortcode"
											type="text"
											id="github-shortcode-name"
											class="regular-text"
											pattern="[A-Za-z0-9_-]+"
											required
											value="<?php echo esc_attr($editing_entry ? $editing_entry['shortcode'] : ''); ?>"
										/>
										<p class="description"><?php esc_html_e('Use only letters, numbers, underscores, and hyphens.', 'contributors-shortcode'); ?></p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="github-shortcode-urls"><?php esc_html_e('Repository API URLs', 'contributors-shortcode'); ?></label>
									</th>
									<td>
										<textarea
											name="urls"
											id="github-shortcode-urls"
											class="large-text code"
											rows="5"
											required
										><?php echo esc_textarea($editing_entry ? implode("\n", $editing_entry['urls']) : ''); ?></textarea>
										<p class="description">
											<?php esc_html_e('Add one GitHub contributors API URL per line. Contributors found in multiple repositories will have their contribution counts combined.', 'contributors-shortcode'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="github-shortcode-title"><?php esc_html_e('Display Title', 'contributors-shortcode'); ?></label>
									</th>
									<td>
										<input
											name="title"
											type="text"
											id="github-shortcode-title"
											class="regular-text"
											required
											value="<?php echo esc_attr($editing_entry ? $editing_entry['title'] : ''); ?>"
										/>
									</td>
								</tr>
							</tbody>
						</table>
						<?php submit_button($editing_entry ? __('Update Shortcode', 'contributors-shortcode') : __('Add Shortcode', 'contributors-shortcode')); ?>
					</form>
				</div>

				<div class="github-contributors-admin__panel">
					<h2><?php esc_html_e('Saved Shortcodes', 'contributors-shortcode'); ?></h2>
					<?php if (empty($entries)) : ?>
						<p><?php esc_html_e('No shortcodes have been configured yet.', 'contributors-shortcode'); ?></p>
					<?php else : ?>
						<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
							<input type="hidden" name="action" value="github_contributors_resync" />
							<?php wp_nonce_field(self::NONCE_ACTION_RESYNC); ?>
							<?php submit_button(__('Re-Sync', 'contributors-shortcode'), 'secondary', 'submit', false); ?>
						</form>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e('Shortcode', 'contributors-shortcode'); ?></th>
									<th><?php esc_html_e('Title', 'contributors-shortcode'); ?></th>
									<th><?php esc_html_e('Repository API URLs', 'contributors-shortcode'); ?></th>
									<th><?php esc_html_e('Actions', 'contributors-shortcode'); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($entries as $entry) : ?>
									<tr>
										<td><code>[<?php echo esc_html($entry['shortcode']); ?>]</code></td>
										<td><?php echo esc_html($entry['title']); ?></td>
										<td>
											<?php foreach ($entry['urls'] as $url) : ?>
												<div><code><?php echo esc_html($url); ?></code></div>
											<?php endforeach; ?>
										</td>
										<td class="github-contributors-admin__actions">
												<a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(add_query_arg(array('page' => self::MENU_SLUG, 'edit_shortcode' => $entry['shortcode']), admin_url('admin.php')), self::NONCE_ACTION_EDIT)); ?>">
													<?php esc_html_e('Edit', 'contributors-shortcode'); ?>
												</a>
											<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
												<input type="hidden" name="action" value="github_contributors_delete" />
												<input type="hidden" name="shortcode" value="<?php echo esc_attr($entry['shortcode']); ?>" />
												<?php wp_nonce_field(self::NONCE_ACTION_DELETE); ?>
												<?php submit_button(__('Delete', 'contributors-shortcode'), 'delete small', '', false, array('onclick' => "return confirm('" . esc_js(__('Delete this shortcode configuration?', 'contributors-shortcode')) . "');")); ?>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	public function handle_save_shortcode() {
		$this->ensure_admin_capability();
		check_admin_referer(self::NONCE_ACTION_SAVE);

		$shortcode = isset($_POST['shortcode']) ? sanitize_key(wp_unslash($_POST['shortcode'])) : '';
		$original_shortcode = isset($_POST['original_shortcode']) ? sanitize_key(wp_unslash($_POST['original_shortcode'])) : '';
		$raw_urls = isset($_POST['urls']) ? sanitize_textarea_field(wp_unslash($_POST['urls'])) : '';
		$urls = '' !== $raw_urls ? $this->sanitize_urls_list($raw_urls) : array();
		$title = isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';

		if ('' === $shortcode || empty($urls) || '' === $title) {
			$this->redirect_with_notice('error', 'missing_fields');
		}

		$entries = $this->get_shortcode_entries();
		$updated_entries = array();
		$matched_existing = false;

		foreach ($entries as $entry) {
			if ($original_shortcode && $entry['shortcode'] === $original_shortcode) {
				$entry = array(
					'shortcode' => $shortcode,
					'urls' => $urls,
					'title' => $title,
				);
				$matched_existing = true;
			} elseif ($entry['shortcode'] === $shortcode && $entry['shortcode'] !== $original_shortcode) {
				$this->redirect_with_notice('error', 'duplicate_shortcode');
			}

			$updated_entries[] = $entry;
		}

		if (!$matched_existing) {
			$updated_entries[] = array(
				'shortcode' => $shortcode,
				'urls' => $urls,
				'title' => $title,
			);
		}

		$this->persist_shortcode_entries($updated_entries, $original_shortcode ?: $shortcode);
		$this->redirect_with_notice('success', $matched_existing ? 'updated' : 'created');
	}

	public function handle_delete_shortcode() {
		$this->ensure_admin_capability();
		check_admin_referer(self::NONCE_ACTION_DELETE);

		$shortcode = isset($_POST['shortcode']) ? sanitize_key(wp_unslash($_POST['shortcode'])) : '';
		if ('' === $shortcode) {
			$this->redirect_with_notice('error', 'missing_shortcode');
		}

		$entries = $this->get_shortcode_entries();
		$updated_entries = array();
		$deleted = false;

		foreach ($entries as $entry) {
			if ($entry['shortcode'] === $shortcode) {
				$deleted = true;
				continue;
			}

			$updated_entries[] = $entry;
		}

		if (!$deleted) {
			$this->redirect_with_notice('error', 'missing_shortcode');
		}

		$this->persist_shortcode_entries($updated_entries, $shortcode);
		$this->redirect_with_notice('success', 'deleted');
	}

	public function handle_resync_shortcodes() {
		$this->ensure_admin_capability();
		check_admin_referer(self::NONCE_ACTION_RESYNC);

		$entries = $this->get_shortcode_entries();
		if (empty($entries)) {
			$this->redirect_with_notice('error', 'missing_shortcode');
		}

		foreach ($entries as $entry) {
			$transient_key = $this->get_transient_key($entry['shortcode']);
			delete_transient($transient_key);

			$contributors = $this->fetch_contributors($entry['urls'], $transient_key);
			if (is_wp_error($contributors)) {
				$this->redirect_with_notice('error', 'resync_failed');
			}
		}

		$this->redirect_with_notice('success', 'resynced');
	}

	private function fetch_contributors($api_urls, $transient_key) {
		$contributors = array();

		foreach ($api_urls as $api_url) {
			$response = wp_remote_get(
				$api_url,
				array(
					'timeout' => 15,
					'headers' => array(
						'Accept' => 'application/json, application/vnd.github+json',
						'User-Agent' => 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/'),
					),
				)
			);

			if (is_wp_error($response)) {
				return $response;
			}

			$status_code = wp_remote_retrieve_response_code($response);
			if (200 !== $status_code) {
				return new WP_Error(
					'github_contributors_http_error',
					sprintf(
						/* translators: %1$d is an HTTP status code, %2$s is a GitHub API URL. */
						__('Remote request failed with status code %1$d for %2$s.', 'contributors-shortcode'),
						(int) $status_code,
						esc_url_raw($api_url)
					)
				);
			}

			$body = wp_remote_retrieve_body($response);
			$data = json_decode($body, true);

			if (!is_array($data)) {
				return new WP_Error(
					'github_contributors_invalid_json',
					__('One of the configured URLs returned invalid JSON.', 'contributors-shortcode')
				);
			}

			foreach ($data as $item) {
				if (!is_array($item) || empty($item['login'])) {
					continue;
				}

				$login = sanitize_text_field($item['login']);
				$contributor_key = strtolower($login);

				if (!isset($contributors[$contributor_key])) {
					$contributors[$contributor_key] = array(
						'login' => $login,
						'html_url' => !empty($item['html_url']) ? esc_url_raw($item['html_url']) : '',
						'avatar_url' => !empty($item['avatar_url']) ? esc_url_raw($item['avatar_url']) : '',
						'contributions' => 0,
					);
				}

				$contributors[$contributor_key]['contributions'] += isset($item['contributions']) ? (int) $item['contributions'] : 0;

				if ('' === $contributors[$contributor_key]['html_url'] && !empty($item['html_url'])) {
					$contributors[$contributor_key]['html_url'] = esc_url_raw($item['html_url']);
				}

				if ('' === $contributors[$contributor_key]['avatar_url'] && !empty($item['avatar_url'])) {
					$contributors[$contributor_key]['avatar_url'] = esc_url_raw($item['avatar_url']);
				}
			}
		}

		$contributors = array_values($contributors);
		usort(
			$contributors,
			static function ($left, $right) {
				if ($left['contributions'] === $right['contributions']) {
					return strcasecmp($left['login'], $right['login']);
				}

				return $right['contributions'] <=> $left['contributions'];
			}
		);

		set_transient($transient_key, $contributors, self::CACHE_TTL);

		return $contributors;
	}

	private function get_shortcode_entries() {
		$entries = get_option(self::OPTION_KEY, array());
		if (!is_array($entries)) {
			return array();
		}

		return self::sanitize_shortcode_entries($entries);
	}

	private function get_shortcode_entry($shortcode) {
		foreach ($this->get_shortcode_entries() as $entry) {
			if ($entry['shortcode'] === $shortcode) {
				return $entry;
			}
		}

		return null;
	}

	private function persist_shortcode_entries($entries, $cache_shortcode = '') {
		$sanitized_entries = self::sanitize_shortcode_entries($entries);
		update_option(self::OPTION_KEY, $sanitized_entries);

		if ($cache_shortcode) {
			delete_transient($this->get_transient_key($cache_shortcode));
		}
	}

	private static function sanitize_shortcode_entries($entries) {
		$sanitized_entries = array();

		foreach ($entries as $entry) {
			if (!is_array($entry)) {
				continue;
			}

			$shortcode = isset($entry['shortcode']) ? sanitize_key($entry['shortcode']) : '';
			$urls = array();
			if (isset($entry['urls']) && is_array($entry['urls'])) {
				foreach ($entry['urls'] as $url) {
					$sanitized_url = esc_url_raw($url);
					if ('' !== $sanitized_url) {
						$urls[$sanitized_url] = $sanitized_url;
					}
				}
			} elseif (!empty($entry['url'])) {
				$sanitized_url = esc_url_raw($entry['url']);
				if ('' !== $sanitized_url) {
					$urls[$sanitized_url] = $sanitized_url;
				}
			}
			$title = isset($entry['title']) ? sanitize_text_field($entry['title']) : '';

			if ('' === $shortcode || empty($urls) || '' === $title) {
				continue;
			}

			$sanitized_entries[$shortcode] = array(
				'shortcode' => $shortcode,
				'urls' => array_values($urls),
				'title' => $title,
			);
		}

		return array_values($sanitized_entries);
	}

	private function sanitize_urls_list($raw_urls) {
		$urls = preg_split('/\r\n|\r|\n/', (string) $raw_urls);
		$sanitized_urls = array();

		foreach ($urls as $url) {
			$sanitized_url = esc_url_raw(trim($url));
			if ('' !== $sanitized_url) {
				$sanitized_urls[$sanitized_url] = $sanitized_url;
			}
		}

		return array_values($sanitized_urls);
	}

	private function get_transient_key($shortcode) {
		return 'github_contributors_' . md5($shortcode);
	}

	private function render_admin_notice() {
		$status = '';
		$message_key = '';

		if (isset($_GET['github_notice'], $_GET['github_message'])) {
			check_admin_referer(self::NONCE_ACTION_NOTICE);
			$status = sanitize_key(wp_unslash($_GET['github_notice']));
			$message_key = sanitize_key(wp_unslash($_GET['github_message']));
		}

		if ('' === $status || '' === $message_key) {
			return;
		}

		$messages = array(
			'created' => __('Shortcode created successfully.', 'contributors-shortcode'),
			'updated' => __('Shortcode updated successfully.', 'contributors-shortcode'),
			'deleted' => __('Shortcode deleted successfully.', 'contributors-shortcode'),
			'resynced' => __('Contributor data re-synced successfully.', 'contributors-shortcode'),
			'resync_failed' => __('Contributor data could not be re-synced from GitHub. Please try again later.', 'contributors-shortcode'),
			'missing_fields' => __('Please fill in the shortcode, at least one repository API URL, and the title fields.', 'contributors-shortcode'),
			'duplicate_shortcode' => __('That shortcode already exists. Please choose a different name.', 'contributors-shortcode'),
			'missing_shortcode' => __('The requested shortcode could not be found.', 'contributors-shortcode'),
		);

		if (!isset($messages[$message_key])) {
			return;
		}

		$notice_class = 'notice notice-success';
		if ('error' === $status) {
			$notice_class = 'notice notice-error';
		}

		printf(
			'<div class="%1$s"><p>%2$s</p></div>',
			esc_attr($notice_class),
			esc_html($messages[$message_key])
		);
	}

	private function ensure_admin_capability() {
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to manage these shortcodes.', 'contributors-shortcode'));
		}
	}

	private function redirect_with_notice($status, $message_key) {
		$redirect_url = add_query_arg(
			array(
				'page' => self::MENU_SLUG,
				'github_notice' => $status,
				'github_message' => $message_key,
				'_wpnonce' => wp_create_nonce(self::NONCE_ACTION_NOTICE),
			),
			admin_url('admin.php')
		);

		wp_safe_redirect($redirect_url);
		exit;
	}

	private function render_message($message) {
		return sprintf(
			'<div class="github-contributors github-contributors--message"><p>%s</p></div>',
			esc_html($message)
		);
	}
}

new GitHub_Contributors_Shortcode();
