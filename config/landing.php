<?php

// Contacts on the public landing page; Admin > Landing Page overrides them. An empty value hides that item.
return [
    'email' => env('LANDING_EMAIL'),
    'whatsapp' => env('LANDING_WHATSAPP', '+62 821-1770-5758'),
    'address' => env('LANDING_ADDRESS', 'Jl. Ciledug Raya No.4d, RT.10/RW.2, Petukangan Utara, Kec. Pesanggrahan, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12260'),
];
