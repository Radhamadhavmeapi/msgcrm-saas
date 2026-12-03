<?php

namespace App\Http\Controllers;

use App\Support\Branding\Brand;
use App\Support\Docs\HelpCentre;
use Inertia\Inertia;
use Inertia\Response;

/** In-app Help (/help, /help/{article}): the same guides as the public docs, with links that stay in the app. */
class HelpController extends Controller
{
    public function __invoke(Brand $brand, ?string $article = null): Response
    {
        $locale = app()->getLocale();
        $a = $article ? HelpCentre::article($article, $locale, $brand->appName, 'help') : null;
        abort_if($article && ! $a, 404);

        return Inertia::render('help/index', [
            ...PublicDocsController::listing($locale, $brand->appName),
            'article' => $a,
            'support' => ['email' => $brand->supportEmail, 'whatsapp' => $brand->supportWhatsapp ?: $brand->supportPhone],
        ]);
    }
}
