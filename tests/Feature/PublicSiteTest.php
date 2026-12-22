<?php

use App\Models\Update;
use Illuminate\Database\Eloquent\Model;

it('shows the localized public home page in English with SEO metadata', function () {
    $englishHome = route('localized.home', ['locale' => 'en'], false);
    $italianHome = route('localized.home', ['locale' => 'it'], false);

    $response = $this->get($englishHome)
        ->assertOk()
        ->assertSee('History must stay true.')
        ->assertSee('PitMetric is motorsport software')
        ->assertSee('pm-home-editorial-title', false)
        ->assertDontSee('Know every lap.')
        ->assertSee('<html lang="en"', false)
        ->assertSee('<title>PitMetric · Motorsport management software</title>', false)
        ->assertSee('<meta property="og:site_name" content="PitMetric">', false);

    $html = $response->getContent();

    preg_match('/<link rel="canonical" href="([^"]+)">/', $html, $canonical);
    preg_match('/<link rel="alternate" hreflang="en" href="([^"]+)">/', $html, $englishAlternate);
    preg_match('/<link rel="alternate" hreflang="it" href="([^"]+)">/', $html, $italianAlternate);

    expect(parse_url($canonical[1] ?? '', PHP_URL_PATH))->toBe($englishHome)
        ->and(parse_url($englishAlternate[1] ?? '', PHP_URL_PATH))->toBe($englishHome)
        ->and(parse_url($italianAlternate[1] ?? '', PHP_URL_PATH))->toBe($italianHome)
        ->and(parse_url($canonical[1] ?? '', PHP_URL_QUERY))->toBeNull()
        ->and(parse_url($englishAlternate[1] ?? '', PHP_URL_QUERY))->toBeNull()
        ->and(parse_url($italianAlternate[1] ?? '', PHP_URL_QUERY))->toBeNull();
});

it('shows the localized public site in Italian', function () {
    $this->get(route('localized.home', ['locale' => 'it']))
        ->assertOk()
        ->assertSee('Lo storico deve restare vero.')
        ->assertSee('PitMetric è un software motorsport')
        ->assertSee('Scopri PitMetric')
        ->assertSee('<html lang="it"', false)
        ->assertSee('<title>PitMetric · Software gestionale per il motorsport</title>', false);
});

it('keeps canonical and alternate links free of internal view parameters and tracking queries', function (string $page) {
    $englishUrl = route('localized.'.$page, ['locale' => 'en']);
    $italianUrl = route('localized.'.$page, ['locale' => 'it']);

    $this->get($italianUrl.'?utm_source=search')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$italianUrl.'">', false)
        ->assertSee('<meta property="og:url" content="'.$italianUrl.'">', false)
        ->assertSee('hreflang="en" href="'.$englishUrl.'"', false)
        ->assertSee('hreflang="it" href="'.$italianUrl.'"', false)
        ->assertSee('hreflang="x-default" href="'.$englishUrl.'"', false);
})->with(['home', 'about', 'app', 'cookies']);

it('keeps only the page number in paginated update canonical links', function () {
    $url = route('localized.updates.index', ['locale' => 'it', 'page' => 2]);

    $this->get($url.'&utm_source=search')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$url.'">', false);
});

it('publishes the same PitMetric website and software identity on both localized home pages', function (string $locale) {
    $homeUrl = route('localized.home', ['locale' => $locale]);
    $rootUrl = url('/');
    $response = $this->get($homeUrl)->assertOk();
    $head = str($response->getContent())->before('</head>')->toString();

    expect(preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $head, $matches))->toBe(1);

    $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    $entities = collect($schema['@graph'])->keyBy('@type');

    expect($entities['WebSite']['@id'])->toBe($rootUrl.'#website')
        ->and($entities['WebSite']['name'])->toBe('PitMetric')
        ->and($entities['WebSite']['alternateName'])->toBe('pitmetric.it')
        ->and($entities['WebSite']['url'])->toBe($rootUrl)
        ->and($entities['WebSite']['mainEntity']['@id'])->toBe($rootUrl.'#software')
        ->and($entities['WebApplication']['@id'])->toBe($rootUrl.'#software')
        ->and($entities['WebApplication']['url'])->toBe($rootUrl)
        ->and($entities['WebApplication']['name'])->toBe('PitMetric')
        ->and($entities['WebPage']['url'])->toBe($homeUrl)
        ->and($entities['WebPage']['inLanguage'])->toBe($locale)
        ->and($entities['WebPage']['isPartOf']['@id'])->toBe($rootUrl.'#website')
        ->and($entities['WebPage']['mainEntity']['@id'])->toBe($rootUrl.'#software');
})->with(['en', 'it']);

it('permanently redirects legacy public urls to the configured default language without a preference', function (string $locale) {
    config(['app.locale' => $locale]);

    $this->get(route('home'))
        ->assertStatus(301)
        ->assertRedirect(route('localized.home', ['locale' => $locale]))
        ->assertHeader('Vary', 'Cookie');
})->with(['en', 'it']);

it('uses temporary non-cacheable redirects for an explicit language preference', function (string $locale) {
    $response = $this->withCookie('pitmetric_locale', $locale)
        ->get(route('home'))
        ->assertStatus(302)
        ->assertRedirect(route('localized.home', ['locale' => $locale]))
        ->assertHeader('Vary', 'Cookie');

    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');

    $this->withCookie('pitmetric_locale', $locale)
        ->get(route('about'))
        ->assertStatus(302)
        ->assertRedirect(route('localized.about', ['locale' => $locale]));
})->with(['en', 'it']);

it('preserves pagination when redirecting the legacy updates index', function () {
    $this->get(route('updates.index', ['page' => 2]))
        ->assertStatus(301)
        ->assertRedirect(route('localized.updates.index', [
            'locale' => 'en',
            'page' => 2,
        ]));
});

it('preserves the localized update slug when redirecting a legacy update url', function () {
    $update = Update::factory()->create();

    $this->withCookie('pitmetric_locale', 'it')
        ->get(route('updates.show', ['update' => $update]))
        ->assertStatus(302)
        ->assertRedirect(route('localized.updates.show', ['locale' => 'it', 'update' => $update]));
});

it('stores a valid language preference', function () {
    $source = route('localized.home', ['locale' => 'en']);

    $this->from($source)
        ->post(route('locale.update'), ['locale' => 'it'])
        ->assertRedirect($source)
        ->assertCookie('pitmetric_locale', 'it');
});

it('rejects an unsupported locale', function () {
    $source = route('localized.home', ['locale' => 'en']);

    $this->from($source)
        ->post(route('locale.update'), ['locale' => 'fr'])
        ->assertRedirect($source)
        ->assertSessionHasErrors('locale');
});

it('does not follow unsafe locale redirect targets', function () {
    $source = route('localized.home', ['locale' => 'en']);

    $this->from($source)
        ->post(route('locale.update'), [
            'locale' => 'it',
            'redirect' => '/%2F%2Fevil.example',
        ])
        ->assertRedirect($source)
        ->assertCookie('pitmetric_locale', 'it');
});

it('shows the localized cookie information page', function () {
    $this->get(route('localized.cookies', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('Cookies on PitMetric');
});

it('shows the localized public about page with the current professional profile and safe contacts', function (string $locale, string $role, string $location, string $availability, string $linkedinLabel, string $partnerNotice) {
    $this->get(route('localized.about', ['locale' => $locale]))
        ->assertOk()
        ->assertSee('Simone Butticè')
        ->assertSee($role)
        ->assertSee($location)
        ->assertSee($availability)
        ->assertSee('Edisoft')
        ->assertSee('PostgreSQL')
        ->assertSee('TypeScript')
        ->assertSee('Wazuh')
        ->assertSee('Founder / Product & Full-Stack Developer')
        ->assertSee('Google Search Console')
        ->assertSee('simonebuttice05@gmail.com')
        ->assertSee('mailto:simonebuttice05@gmail.com', false)
        ->assertSee('href="https://it.linkedin.com/in/simone-buttice-b8a73523a"', false)
        ->assertSee('aria-label="'.$linkedinLabel.'"', false)
        ->assertSee('pm-about-linkedin', false)
        ->assertDontSee('tel:', false)
        ->assertSee('media/simone-buttice-profile.webp', false)
        ->assertSee($partnerNotice);
})->with([
    ['en', 'Full-Stack Developer · PHP · TypeScript · SQL', 'Cuneo, Piedmont, Italy', 'Open to relocating to Turin · Remote / hybrid', 'Follow me on LinkedIn', 'Active development partners use PitMetric 100% free'],
    ['it', 'Sviluppatore full-stack · PHP · TypeScript · SQL', 'Cuneo, Piemonte, Italia', 'Disponibile al trasferimento a Torino · Remoto / ibrido', 'Seguimi su LinkedIn', 'PitMetric è 100% gratuito'],
]);

it('lists published updates on the localized updates page', function () {
    $published = Update::factory()->create([
        'title' => 'Published update',
    ]);

    Update::factory()->draft()->create([
        'title' => 'Draft update',
    ]);

    $this->get(route('localized.updates.index', ['locale' => 'en']))
        ->assertOk()
        ->assertSee($published->title)
        ->assertDontSee('Draft update');
});

it('keeps legacy update rows readable before the media migration is applied', function () {
    Model::preventAccessingMissingAttributes();

    try {
        $update = new Update;
        $update->setRawAttributes([
            'title' => 'Legacy update',
            'excerpt' => 'Legacy excerpt',
            'content' => 'Legacy content',
        ], true);
        $update->exists = true;

        expect($update->titleForLocale('it'))->toBe('Legacy update')
            ->and($update->excerptForLocale('it'))->toBe('Legacy excerpt')
            ->and($update->contentForLocale('it'))->toBe('Legacy content')
            ->and($update->mediaSource())->toBeNull();
    } finally {
        Model::preventAccessingMissingAttributes(false);
    }
});

it('shows localized update copy and alternates when the Italian translation is complete', function () {
    $update = Update::factory()->create([
        'title' => 'English update',
        'excerpt' => 'English excerpt',
        'content' => 'English content',
        'title_it' => 'Aggiornamento italiano',
        'excerpt_it' => 'Riassunto italiano',
        'content_it' => 'Contenuto italiano',
    ]);

    $englishUrl = route('localized.updates.show', ['locale' => 'en', 'update' => $update]);
    $italianUrl = route('localized.updates.show', ['locale' => 'it', 'update' => $update]);

    $this->get($italianUrl)
        ->assertOk()
        ->assertSee('Aggiornamento italiano')
        ->assertSee('Riassunto italiano')
        ->assertSee('Contenuto italiano')
        ->assertSee('<html lang="it"', false)
        ->assertSee('<link rel="canonical" href="'.$italianUrl.'">', false)
        ->assertSee('hreflang="en" href="'.$englishUrl.'"', false)
        ->assertSee('hreflang="it" href="'.$italianUrl.'"', false);
});

it('canonicalizes an untranslated Italian update to English without an Italian alternate', function () {
    $update = Update::factory()->create([
        'title' => 'English only update',
        'excerpt' => 'English only excerpt',
        'content' => 'English only content',
        'title_it' => null,
        'excerpt_it' => null,
        'content_it' => null,
    ]);

    $englishUrl = route('localized.updates.show', ['locale' => 'en', 'update' => $update]);
    $italianUrl = route('localized.updates.show', ['locale' => 'it', 'update' => $update]);

    $this->get($italianUrl)
        ->assertOk()
        ->assertSee('English only update')
        ->assertSee('English only excerpt')
        ->assertSee('English only content')
        ->assertSee('<html lang="en"', false)
        ->assertSee('<link rel="canonical" href="'.$englishUrl.'">', false)
        ->assertSee('hreflang="en" href="'.$englishUrl.'"', false)
        ->assertDontSee('hreflang="it"', false);
});

it('shows a published update on its localized English url', function () {
    $update = Update::factory()->create();

    $this->get(route('localized.updates.show', ['locale' => 'en', 'update' => $update]))
        ->assertOk()
        ->assertSee($update->title)
        ->assertSee($update->excerpt);
});

it('returns 404 for a draft update on a localized url', function () {
    $update = Update::factory()->draft()->create();

    $this->get(route('localized.updates.show', ['locale' => 'en', 'update' => $update]))
        ->assertNotFound();
});

it('publishes only indexable localized pages in the sitemap', function () {
    $translated = Update::factory()->create([
        'title' => 'Translated update',
        'excerpt' => 'English excerpt',
        'content' => 'English content',
        'title_it' => 'Aggiornamento tradotto',
        'excerpt_it' => 'Riassunto italiano',
        'content_it' => 'Contenuto italiano',
    ]);

    $englishOnly = Update::factory()->create([
        'title' => 'English sitemap update',
        'excerpt' => 'English excerpt',
        'content' => 'English content',
        'title_it' => null,
        'excerpt_it' => null,
        'content_it' => null,
    ]);

    $translatedItalianUrl = route('localized.updates.show', ['locale' => 'it', 'update' => $translated]);
    $englishOnlyEnglishUrl = route('localized.updates.show', ['locale' => 'en', 'update' => $englishOnly]);
    $englishOnlyItalianUrl = route('localized.updates.show', ['locale' => 'it', 'update' => $englishOnly]);

    $response = $this->get(route('sitemap'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('localized.home', ['locale' => 'en']), false)
        ->assertSee(route('localized.home', ['locale' => 'it']), false)
        ->assertSee($translatedItalianUrl, false)
        ->assertSee($englishOnlyEnglishUrl, false)
        ->assertDontSee($englishOnlyItalianUrl, false)
        ->assertDontSee(route('demo.public'), false)
        ->assertDontSee(route('game-dev'), false);

    expect($response->getContent())->toStartWith('<?xml version="1.0" encoding="UTF-8"?>');
    expect(simplexml_load_string($response->getContent()))->toBeInstanceOf(SimpleXMLElement::class);
});

it('serves appropriately sized home images and defers the offscreen garage photograph', function () {
    $this->get(route('localized.home', ['locale' => 'en']))
        ->assertSuccessful()
        ->assertSee('srcset="https://images.unsplash.com/photo-1656978766399-1e117a291918', false)
        ->assertSee('sizes="100vw" loading="eager" fetchpriority="high"', false)
        ->assertSee('sizes="(min-width: 1024px) 50vw, 100vw" loading="lazy" decoding="async"', false);
});
