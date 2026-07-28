<?php
/**
 * Plugin Name: AI SEO Optimizer
 * Plugin URI:  https://github.com/dragangurinovic/ai-seo-plugin
 * Description: AI-powered SEO automation compatible with Yoast SEO. Uses Claude AI to generate meta descriptions, keywords, focus keyphrases, SEO titles, image ALT text, and Open Graph/Twitter Card meta.
 * Version:     1.0.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author:      Dragan Gurinovic
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ai-seo-optimizer
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('AISP_VERSION', '1.0.0');
define('AISP_FILE', __FILE__);
define('AISP_DIR', plugin_dir_path(__FILE__));
define('AISP_URL', plugin_dir_url(__FILE__));
define('AISP_BASENAME', plugin_basename(__FILE__));

require_once AISP_DIR . 'vendor/autoload.php';
require_once AISP_DIR . 'includes/class-api-client.php';
require_once AISP_DIR . 'includes/class-activity-log.php';
require_once AISP_DIR . 'includes/class-settings.php';
require_once AISP_DIR . 'includes/class-post-processor.php';
require_once AISP_DIR . 'includes/class-image-processor.php';
require_once AISP_DIR . 'includes/class-social-processor.php';
require_once AISP_DIR . 'includes/class-bulk-processor.php';
require_once AISP_DIR . 'includes/class-rest-api.php';
require_once AISP_DIR . 'includes/class-post-metabox.php';
require_once AISP_DIR . 'includes/class-updater.php';
require_once AISP_DIR . 'includes/class-plugin.php';

AISP\Plugin::instance();
