<?php

namespace App\Http\Controllers;

use App\Music\Deezer;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(Deezer $deezer): Response
    {
        $urls = [route('home'), route('search')];

        foreach (array_keys(config('music.genres')) as $slug) {
            $urls[] = route('genre.show', $slug);
        }
        foreach ($deezer->chart(100) as $track) {
            array_push($urls, $track->url(), ...array_filter([$track->artistUrl(), $track->albumUrl()]));
        }
        foreach ([...$deezer->chartPlaylists(20), ...$deezer->chartAlbums(20)] as $list) {
            $urls[] = $list->url();
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (array_unique($urls) as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc></url>'."\n";
        }

        return response($xml.'</urlset>'."\n")
            ->header('Content-Type', 'application/xml; charset=UTF-8')
            ->setPublic()->setMaxAge(3600);
    }
}
