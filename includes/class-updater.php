<?php

declare(strict_types=1);

namespace AISP;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

final class Updater
{
    private const GITHUB_REPO = 'https://github.com/dragangurinovic/ai-seo-plugin';

    public function register(): void
    {
        add_action('init', $this->initUpdateChecker(...));
    }

    private function initUpdateChecker(): void
    {
        $updateChecker = PucFactory::buildUpdateChecker(
            self::GITHUB_REPO,
            AISP_FILE,
            'ai-seo-optimizer',
        );

        $updateChecker->setBranch('main');
        $updateChecker->getVcsApi()->enableReleaseAssets();

        $token = Settings::get('github_token');
        if (is_string($token) && $token !== '') {
            $updateChecker->setAuthentication($token);
        }
    }
}
