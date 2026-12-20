<?php

declare(strict_types=1);

namespace CPSIT\KernUx\Tests\Unit\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The EXT:solr templates of the kern-ux/search-solr set.
 *
 * Results only render against a running Solr server, which CI does not have, so these
 * checks read the files. Each one guards a failure that shows no error: a missing
 * override falls back to EXT:solr's Bootstrap markup, a renamed section breaks the
 * EXT:solr templates this set leaves alone, and a page that does not opt into indexing
 * leaves the index empty.
 */
final class SolrTemplateTest extends UnitTestCase
{
    private const EXT_ROOT = __DIR__ . '/../../..';

    /**
     * @return array<string, array{string}>
     */
    public static function solrTemplates(): array
    {
        return [
            'results' => ['Resources/Private/Templates/Solr/Search/Results.html'],
            'form' => ['Resources/Private/Templates/Solr/Search/Form.html'],
            'solr not available' => ['Resources/Private/Templates/Solr/Search/SolrNotAvailable.html'],
            'form partial' => ['Resources/Private/Partials/Solr/Search/Form.html'],
            'summary partial' => ['Resources/Private/Partials/Solr/Result/Summary.html'],
            'document partial' => ['Resources/Private/Partials/Solr/Result/Document.html'],
            'pagination partial' => ['Resources/Private/Partials/Solr/Result/Pagination.html'],
            'facets partial' => ['Resources/Private/Partials/Solr/Result/Facets.html'],
            'active facets partial' => ['Resources/Private/Partials/Solr/Result/FacetsActive.html'],
            'sorting partial' => ['Resources/Private/Partials/Solr/Result/Sorting.html'],
            'options facet partial' => ['Resources/Private/Partials/Solr/Facets/Options.html'],
        ];
    }

    #[Test]
    #[DataProvider('solrTemplates')]
    public function shipsTheTemplateSolrWillLookFor(string $relative): void
    {
        self::assertFileExists(
            self::EXT_ROOT . '/' . $relative,
            'EXT:solr resolves templates and partials by name. A missing file falls back to '
            . 'its own Bootstrap markup, which renders without KERN classes and without any '
            . 'error to notice it by.',
        );
    }

    #[Test]
    #[DataProvider('solrTemplates')]
    public function usesOnlyClassesTheKernDistributionDefines(string $relative): void
    {
        $css = self::kernCss();
        $markup = (string)file_get_contents(self::EXT_ROOT . '/' . $relative);

        preg_match_all('/kern-[a-z0-9_-]+/', $markup, $matches);

        $invented = [];
        foreach (array_unique($matches[0]) as $class) {
            if (preg_match('/\.' . preg_quote($class, '/') . '(?![\w-])/', $css) !== 1) {
                $invented[] = $class;
            }
        }
        sort($invented);

        self::assertSame(
            [],
            $invented,
            "These classes are not defined anywhere in the KERN distribution:\n  "
            . implode("\n  ", $invented),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function partialsSolrRendersBySection(): array
    {
        return [
            'search form' => ['Search/Form.html', 'Form'],
            'result document' => ['Result/Document.html', 'Document'],
            'pagination' => ['Result/Pagination.html', 'Pagination'],
            'facets' => ['Result/Facets.html', 'Facets'],
            'active facets' => ['Result/FacetsActive.html', 'FacetsActive'],
            'sorting' => ['Result/Sorting.html', 'Sorting'],
        ];
    }

    #[Test]
    #[DataProvider('partialsSolrRendersBySection')]
    public function keepsTheSectionEXTSolrRendersItsPartialBy(string $partial, string $section): void
    {
        $markup = (string)file_get_contents(self::EXT_ROOT . '/Resources/Private/Partials/Solr/' . $partial);

        self::assertStringContainsString(
            '<f:section name="' . $section . '">',
            $markup,
            'EXT:solr\'s own templates render this partial by that section, and the set '
            . 'overrides the partial for them too. Without the section they render nothing.',
        );
    }

    #[Test]
    public function registersItsViewPathsAboveSolrOwn(): void
    {
        $setup = self::siteSetSetup();

        foreach (
            [
                'templateRootPaths' => 'EXT:kern_ux/Resources/Private/Templates/Solr/',
                'partialRootPaths' => 'EXT:kern_ux/Resources/Private/Partials/Solr/',
            ] as $kind => $expectedPath
        ) {
            $matched = preg_match(
                '/^\s*' . $kind . '\.(\d+)\s*=\s*' . preg_quote($expectedPath, '/') . '/m',
                $setup,
                $matches,
            );
            self::assertSame(1, $matched, "The set does not register a Solr {$kind} entry.");

            // EXT:solr puts its own paths at 0 and 10. Fluid resolves the highest index first.
            self::assertGreaterThan(10, (int)$matches[1], "The Solr {$kind} entry does not outrank EXT:solr's own.");
        }
    }

    #[Test]
    public function optsEveryPageIntoIndexing(): void
    {
        self::assertMatchesRegularExpression(
            '/^config\.index_enable\s*=\s*1$/m',
            self::siteSetSetup(),
            'Without config.index_enable EXT:solr answers every page with "indexing disabled", '
            . 'logs nothing, and the index stays empty.',
        );
    }

    #[Test]
    public function marksTheSearchFieldForSuggestionsWhenEXTSolrOffersThem(): void
    {
        foreach (['Results.html', 'Form.html'] as $template) {
            self::assertStringContainsString(
                'suggest: typoScriptConfiguration.suggest}',
                (string)file_get_contents(self::EXT_ROOT . '/Resources/Private/Templates/Solr/Search/' . $template),
                "{$template} does not tell the form partial whether suggestions are on.",
            );
        }
        self::assertStringContainsString(
            '<f:if condition="{suggest}"> data-kernt3-suggest=""',
            (string)file_get_contents(self::EXT_ROOT . '/Resources/Private/Partials/Solr/Search/Form.html'),
        );
        self::assertMatchesRegularExpression(
            '/^plugin\.tx_solr\.suggest = \{\$kernUx\.search\.suggest\}$/m',
            self::siteSetSetup(),
            'The endpoint and the marked fields follow one setting; apart, a field asks an endpoint that is not there.',
        );
    }

    #[Test]
    public function linksNewsHitsToTheDetailPageOfNewsOwnSetting(): void
    {
        $setup = (string)file_get_contents(self::EXT_ROOT . '/Configuration/Sets/SearchSolrNews/setup.typoscript');

        // EXT:solr's example reads plugin.tx_news.settings.detailPid, which a site on
        // news's site set does not define: every news hit would link nowhere.
        self::assertMatchesRegularExpression('/^\s*url\.default\.typolink\.parameter = \{\$news\.pages\.detail\}$/m', $setup);
        self::assertMatchesRegularExpression('/^\s*rootline = \{\$news\.pages\.detail\}$/m', $setup);
    }

    private static function siteSetSetup(): string
    {
        return (string)file_get_contents(self::EXT_ROOT . '/Configuration/Sets/SearchSolr/setup.typoscript');
    }

    private static function kernCss(): string
    {
        $file = self::EXT_ROOT . '/Resources/Public/Vendor/KernUx/kern.css';
        if (!is_file($file)) {
            self::markTestSkipped(
                'The KERN distribution is not fetched here. Run kern-ux:assets:install; the '
                . 'CI job that owns this check does.',
            );
        }

        return (string)file_get_contents($file);
    }
}
