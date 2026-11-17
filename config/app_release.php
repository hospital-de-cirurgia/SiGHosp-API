<?php

return [

    /*
    | Versão Android que o app instalado precisa ter para abrir.
    | versionCode do APK (android.versionCode no app.json).
    | Quem estiver abaixo de min_version_code vê a tela de atualização.
    | Suba o mínimo só depois que o APK novo estiver no link.
    */
    'android' => [
        'min_version_code' => (int) env('APP_ANDROID_MIN_VERSION_CODE', 9),
        'latest_version_code' => (int) env('APP_ANDROID_LATEST_VERSION_CODE', 9),
        'url' => env('APP_ANDROID_UPDATE_URL'),
        'message' => env('APP_ANDROID_UPDATE_MESSAGE', 'Há uma versão nova do SIGHosp. Atualize para continuar.'),
    ],

];
