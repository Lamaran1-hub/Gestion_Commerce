@include('errors._page', [
    'code' => 429,
    'titre' => 'Trop de tentatives',
    'message' => 'Merci de patienter un instant avant de réessayer.',
    'boutonTexte' => 'Réessayer',
    'boutonHref' => request()->header('referer') ?: url()->full(),
])
