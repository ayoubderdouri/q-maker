<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Invitation au questionnaire</title>
</head>
<body>
    <h1>{{ $surveyTitle }}</h1>
    <p>Bonjour {{ $participantName }},</p>
    <p>Vous êtes invité(e) à participer à ce questionnaire.</p>
    <p><a href="{{ $shareUrl }}">Accéder au questionnaire</a></p>
    <p><strong>Votre code d’accès :</strong> {{ $accessCode }}</p>
    @if ($accessMode === 'protected')
        <p>Ce code est nécessaire pour accéder au questionnaire.</p>
    @else
        <p>Le questionnaire est public ; le code est fourni à titre informatif.</p>
    @endif
    <p>Merci pour votre participation.</p>
</body>
</html>
