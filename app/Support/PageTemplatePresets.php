<?php

namespace App\Support;

/** Section blueprints for the two supported Add Page presets. */
class PageTemplatePresets
{
    public const DEVELOPMENT = 'development';
    public const AMAZON = 'amazon';

    /**
     * Keep the section IDs, types and order aligned with the authored examples
     * in database/seeders/content. Content itself always starts blank.
     */
    private const SECTIONS = [
        self::DEVELOPMENT => [
            ['hero', 'serviceHero'], ['logos', 'serLogo'], ['sub-service', 'subService'],
            ['cta-one', 'ctaOne'], ['pricing', 'serPrice'], ['expert-team', 'expertTeam'],
            ['feature-comparison', 'featureComparison'], ['sub-service-2', 'subService'],
            ['why-business', 'serWhyBusiness'], ['goals', 'goals'], ['why-trust', 'whyTrust'],
            ['real-world-ticker', 'realWorldTicker'], ['ser-table', 'serTable'],
            ['ser-cta', 'serCta'], ['ser-faq', 'serFaq'], ['ser-cta-two', 'serCtaTwo'],
            ['development-cost', 'developmentCost'], ['table-of-content', 'tableOfContent'],
            ['ser-cta-three', 'serCtaThree'], ['ser-contact-form', 'serContactForm'],
        ],
        self::AMAZON => [
            ['hero', 'amzHero'], ['stats', 'amzStats'], ['brands', 'amzBrands'], ['gaps', 'amzGaps'],
            ['services', 'amzServices'], ['benefits', 'amzBenefits'], ['results', 'amzResults'], ['proof', 'amzProof'],
            ['process', 'amzSteps'], ['pricing', 'amzPricing'], ['compare', 'amzCompare'], ['team', 'amzTeam'],
            ['audience', 'amzAudience'], ['audit', 'amzAudit'], ['faq', 'amzFaq'], ['contact', 'amzContact'],
        ],
    ];

    public static function sections(string $preset): array
    {
        if (! isset(self::SECTIONS[$preset])) {
            throw new \InvalidArgumentException('Unknown page template preset.');
        }

        return array_map(static function (array $definition): array {
            $section = SectionDocument::blankSection($definition[1]);
            $section['id'] = $definition[0];

            return $section;
        }, self::SECTIONS[$preset]);
    }
}
