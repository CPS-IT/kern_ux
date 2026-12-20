<?php

declare(strict_types=1);

namespace CPSIT\KernUx\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * EXT:solr's page indexer and indexed_search take a page's text from between the
 * TYPO3SEARCH markers, and from the whole page when there are none. Without them every
 * page's header, navigation, breadcrumb and footer went into the index, so a search for
 * a menu entry matched every page of the site.
 */
final class SearchIndexMarkersTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'friendsoftypo3/content-blocks',
        'cpsit/kern-ux',
    ];

    #[Test]
    public function marksTheMainLandmarkAndNothingElseForTheSearchIndexer(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 1, 'pid' => 0, 'is_siteroot' => 1, 'title' => 'Start', 'slug' => '/',
        ]);
        $site = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($site);
        GeneralUtility::writeFile($site . '/config.yaml', <<<'YAML'
            base: 'http://localhost/'
            rootPageId: 1
            dependencies:
              - kern-ux/kern-ux
            languages:
              -
                title: Deutsch
                enabled: true
                languageId: 0
                base: /
                locale: de_DE.UTF-8
                navigationTitle: Deutsch
                flag: de
            YAML);

        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/'));
        $html = (string)$response->getBody();
        self::assertSame(200, $response->getStatusCode(), mb_substr(strip_tags($html), 0, 1000));

        self::assertSame(1, substr_count($html, '<!--TYPO3SEARCH_begin-->'));
        self::assertSame(1, substr_count($html, '<!--TYPO3SEARCH_end-->'));
        self::assertStringContainsString('<main id="main"><!--TYPO3SEARCH_begin-->', $html);
        self::assertStringContainsString('<!--TYPO3SEARCH_end--></main>', $html);
    }
}
