<?php

return [

    'http' => [
        'timeout' => (int) env('MUSIC_HTTP_TIMEOUT', 8),
        'retries' => (int) env('MUSIC_HTTP_RETRIES', 1),
    ],

    'cache' => [
        // Seconds. Charts and search change often; tracks, artists and albums rarely.
        'lists_ttl' => (int) env('MUSIC_CACHE_LISTS_TTL', 900),
        'entity_ttl' => (int) env('MUSIC_CACHE_ENTITY_TTL', 21600),
        'search_ttl' => (int) env('MUSIC_CACHE_SEARCH_TTL', 600),
    ],

    'page_size' => (int) env('MUSIC_PAGE_SIZE', 30),

    'search' => [
        'min_length' => 2,
        'max_length' => 80,
        'rate_limit' => (int) env('SEARCH_RATE_LIMIT', 30), // per minute per user/IP
    ],

    // Official catalogue: Deezer public API (free, no key). Audio here is a 30 s preview.
    'deezer' => [
        'base_url' => rtrim(env('DEEZER_API_URL', 'https://api.deezer.com'), '/'),
        // Shown first on the home page. 1116188761 = "Top Indonesia" by Deezer Charts.
        'featured_playlist' => env('DEEZER_FEATURED_PLAYLIST_ID', '1116188761'),
    ],

    // Full-length playback: official YouTube uploads, matched server-side.
    // Without a key the player falls back to Deezer's 30 s preview.
    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY'),
        'base_url' => rtrim(env('YOUTUBE_API_URL', 'https://www.googleapis.com/youtube/v3'), '/'),
        'region' => env('YOUTUBE_REGION', 'ID'),
        'match_ttl_days' => (int) env('YOUTUBE_MATCH_TTL_DAYS', 30),
        'max_duration_diff' => (int) env('YOUTUBE_MAX_DURATION_DIFF', 45), // seconds
    ],

    'play' => [
        'rate_limit' => (int) env('PLAY_RATE_LIMIT', 60),
    ],

    'lyrics' => [
        'enabled' => (bool) env('LYRICS_ENABLED', true),
        'base_url' => rtrim(env('LRCLIB_URL', 'https://lrclib.net/api'), '/'),
        'user_agent' => env('LRCLIB_USER_AGENT', 'Musix (self-hosted)'),
        'ttl' => (int) env('LYRICS_CACHE_TTL', 86400),
        'rate_limit' => (int) env('LYRICS_RATE_LIMIT', 30),
    ],

    // Personal recommendations from what each signed-in user plays, saves, searches and opens.
    'taste' => [
        'half_life_days' => (int) env('TASTE_HALF_LIFE_DAYS', 21), // older habits count half as much
        'max_per_type' => 200, // signals kept per user and type
        'weights' => [
            'play' => ['track' => 3, 'artist' => 2, 'album' => 1, 'genre' => 1],
            'save' => ['track' => 5, 'artist' => 4, 'album' => 2, 'genre' => 2],
            'search' => ['artist' => 2],
            'visit' => ['artist' => 1, 'album' => 1, 'genre' => 1],
        ],
    ],

    'library' => [
        'rate_limit' => (int) env('LIBRARY_RATE_LIMIT', 60),
        'max_tracks' => (int) env('LIBRARY_MAX_TRACKS', 5000),
    ],

    // slug => [label, Deezer genre id]
    'genres' => [
        'pop' => ['Pop', 132],
        'hip-hop' => ['Hip-hop', 116],
        'rnb' => ['R&B', 165],
        'rock' => ['Rock', 152],
        'dance' => ['Dance', 113],
        'electro' => ['Electro', 106],
        'alternative' => ['Alternative', 85],
        'asian' => ['Asian', 16],
        'jazz' => ['Jazz', 129],
        'soul-funk' => ['Soul & funk', 169],
        'latin' => ['Latin', 197],
        'reggae' => ['Reggae', 144],
        'folk' => ['Folk', 466],
        'metal' => ['Metal', 464],
        'soundtrack' => ['Film & games', 173],
        'classical' => ['Classical', 98],
    ],
];
