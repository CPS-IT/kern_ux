<?php

declare(strict_types=1);

namespace CPSIT\KernUx\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The kern-ux/search-solr set on a real frontend request, without a Solr server.
 *
 * CI has no Solr, and EXT:solr answers an unreachable server with its "not available"
 * template. That one request still proves what breaks silently otherwise: the set loads
 * on both TYPO3 majors - on 13 without EXT:solr's own set, which only 14 ships - and its
 * view paths outrank EXT:solr's Bootstrap templates.
 */
final class SolrSearchSetTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['install', 'reports', 'scheduler', 'tstemplate'];

    protected array $testExtensionsToLoad = [
        'friendsoftypo3/content-blocks',
        'apache-solr-for-typo3/solr',
        'cpsit/kern-ux',
    ];

    #[Test]
    public function answersAnUnreachableSolrWithTheKernNotice(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1, 'pid' => 0, 'is_siteroot' => 1, 'title' => 'Suche', 'slug' => '/',
        ]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'uid' => 1, 'pid' => 1, 'CType' => 'solr_pi_results', 'colPos' => 0,
        ]);
        $site = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($site);
        // Port 1 refuses every connection, which is what a server that is down looks like.
        GeneralUtility::writeFile($site . '/config.yaml', <<<'YAML'
            base: 'http://localhost/'
            rootPageId: 1
            dependencies:
              - kern-ux/kern-ux
              - kern-ux/search-solr
            solr_enabled_read: true
            solr_scheme_read: http
            solr_host_read: 127.0.0.1
            solr_port_read: 1
            solr_path_read: /
            languages:
              -
                title: Deutsch
                enabled: true
                languageId: 0
                base: /
                locale: de_DE.UTF-8
                navigationTitle: Deutsch
                flag: de
                solr_core_read: core_de
            YAML);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/'))->withQueryParameter('tx_solr[q]', 'Bauantrag'),
        );
        $html = (string)$response->getBody();

        self::assertStringContainsString('<div class="kern-alert kern-alert--warning">', $html, mb_substr(strip_tags($html), 0, 1000));
        self::assertStringContainsString('Die Suche ist nicht verfügbar', $html);
        self::assertStringNotContainsString('class="tx_solr container"', $html, 'EXT:solr\'s own Bootstrap layout rendered.');
    }
}
