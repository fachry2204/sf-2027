import io
p = 'resources/views/layouts/guest.blade.php'
s = io.open(p, encoding='utf-8', newline='').read()
nl = '\r\n' if '\r\n' in s else '\n'
old = "    <title>@yield('title') | SoundFresh</title>" + nl
assert s.count(old) == 1
new = old + nl.join([
    "    {{-- Link preview when a sign-in or sign-up link is shared. No og:url: these links can carry private tokens. --}}",
    '    <meta name="description" content="Rilis lagu ke Spotify, Apple Music, YouTube Music, dan TikTok, plus publishing musik.">',
    '    <meta property="og:type" content="website">',
    '    <meta property="og:site_name" content="SoundFresh">',
    '    <meta property="og:title" content="SoundFresh | Aggregator Musik Gratis Indonesia">',
    '    <meta property="og:description" content="Rilis lagu ke Spotify, Apple Music, YouTube Music, dan TikTok, plus publishing musik.">',
    '    <meta property="og:image" content="{{ asset(\'images/og-share.jpg\') }}">',
    '    <meta property="og:image:width" content="1200">',
    '    <meta property="og:image:height" content="630">',
    '    <meta name="twitter:card" content="summary_large_image">',
]) + nl
io.open(p, 'w', encoding='utf-8', newline='').write(s.replace(old, new))
