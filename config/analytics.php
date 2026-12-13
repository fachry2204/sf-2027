<?php

// Competitor notes shown on the admin Analytics page and given to the AI as context.
// Verify against each company's site before acting: pricing and offers change.
// Company sites last checked 2026-12.
return [
    'competitors' => [
        'aggregator' => [
            ['name' => 'ONErpm', 'type' => 'Global distributor (office in Indonesia)', 'strength' => 'Wide network, label and creator services, YouTube focus', 'gap' => 'Local support, Indonesian onboarding, simple contract'],
            ['name' => 'Believe / TuneCore', 'type' => 'Global distributor', 'strength' => 'Big brand, analytics tools, artist services', 'gap' => 'Rupiah pricing, local payout, WhatsApp support'],
            ['name' => 'DistroKid', 'type' => 'Subscription aggregator', 'strength' => 'Cheap, fast, unlimited uploads', 'gap' => 'Human support, integrated publishing, local payouts'],
            ['name' => 'Creates', 'type' => 'Local aggregator', 'strength' => 'Free distribution, legal cover song licences', 'gap' => 'Publishing and split sheets in the same account, human support'],
            ['name' => 'Euphoria Media', 'type' => 'Local distributor and publisher', 'strength' => 'Distribution, publishing, rights management and promotion', 'gap' => 'Self-service sign-up, transparent split per platform'],
            ['name' => 'Musicblast', 'type' => 'Local aggregator', 'strength' => 'Early local player, states more than 45,000 songs released', 'gap' => 'Publishing, split sheets, royalty reports per platform'],
            ['name' => 'Netrilis', 'type' => 'Local aggregator', 'strength' => 'Long-running local distributor, worldwide platforms', 'gap' => 'Publishing, analytics, human support'],
            ['name' => 'Dominasi Music', 'type' => 'Local aggregator and label', 'strength' => '150+ platforms, official ISRC/UPC, YouTube Content ID', 'gap' => 'Publishing, split sheets, analytics'],
        ],
        'publishing' => [
            ['name' => 'WAMI', 'type' => 'Collecting society (LMK)', 'strength' => 'Represents thousands of writers and publishers, collects digital royalties', 'gap' => 'Not a rival: help artists register works and split sheets'],
            ['name' => 'KCI', 'type' => 'Collecting society (LMK)', 'strength' => 'Long-standing, wide writer base', 'gap' => 'Make registration with an LMK easy through SoundFresh'],
            ['name' => 'RAI', 'type' => 'Collecting society (LMK)', 'strength' => 'Strong in dangdut', 'gap' => 'Dangdut and regional segment: dedicated onboarding'],
            ['name' => 'Sony Music Publishing', 'type' => 'Global publisher', 'strength' => 'Large catalogue, operates in Indonesia', 'gap' => 'Independent musicians that big publishers do not reach'],
        ],
    ],
    // Positioning and marketing playbook shown on the Insights tab. Written as directions, not forecasts: no figures.
    'strategy' => [
        'differentiators' => [
            ['One door: Aggregator + Publishing', 'Releases, royalties and copyright in a single account; most competitors offer only one of them.'],
            ['Local and transparent', 'Royalty reports per platform with a clear user/system split, in rupiah.'],
            ['Digital split sheets', 'Sign and settle copyright shares without paper documents.'],
            ['Human support', 'The team reviews releases and helps with revisions; replies via WhatsApp.'],
        ],
        'aggregator' => [
            ['Positioning', 'Release, track and get paid with less worry', 'Aim at independent musicians, small labels and creators. Lead with royalty transparency in rupiah and real human help.', 'New sign-ups'],
            ['Acquisition', 'TikTok, Instagram, music communities and campuses', 'Educational content (how to release to Spotify), collaborations with local musicians and regional communities, and an artist referral programme.', 'Cost per new artist'],
            ['Activation', 'First release with free guidance', 'A "First Release" pack: checklist, fast review and a feature on SoundFresh channels.', 'Days from sign-up to first release'],
            ['Retention', 'Re-engage artists silent for 90 days', 'Use Communication (broadcast + announcement), regular release reminders and monthly royalty summaries.', 'Active artists'],
        ],
        'publishing' => [
            ['Positioning', 'Protect your song from day one', 'Aim at songwriters and artists who already release through SoundFresh (cross-sell). Message: copyright recorded properly, clear split sheets, no lost royalties.', 'Publishing penetration'],
            ['Cross-sell', 'Artist dashboard, email and announcements', 'A publishing banner on the overview, an invitation after the first release goes live, and a short split-sheet guide.', 'Requests from aggregator artists'],
            ['Education', 'LMK, WAMI/KCI and writer rights', 'Webinars and articles on writer royalties, aggregator vs publishing, and how to register with an LMK.', 'Webinar attendees who submit'],
            ['Partnerships', 'Labels, writer communities, music campuses', 'A publishing pack for communities and small labels with group pricing.', 'Group requests per quarter'],
        ],
    ],
];
