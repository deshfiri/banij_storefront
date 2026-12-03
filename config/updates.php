<?php

/*
|--------------------------------------------------------------------------
| Updates from Banij (D49)
|--------------------------------------------------------------------------
|
| A new version is installed only when it carries a signature made with the
| private half of one of these keys, which is kept outside Banij and outside
| every store. With no key here the updater is off.
|
*/

return [

    // Base64 Ed25519 public keys. More than one only while a key is being replaced.
    'public_keys' => [
        'tqjIHYZ8o0V0cO/xVvDKVBUbbkjk3Fo8PHWmSqL9DYk=',
    ],

    // Seconds one request may work before it stops and waits to be called again.
    'seconds_per_run' => 15,

    // A swap that is not confirmed good in this time is undone by the guard.
    'confirm_within_seconds' => 300,

];
