<?php

return [

    /*
     * Khusus pengembangan/demo: paksa status toko tanpa melihat jam operasional.
     * Isi "buka" atau "tutup". Kosongkan agar mengikuti tabel jam_operasional.
     */
    'paksa_status' => env('TOKO_PAKSA_STATUS') ?: null,

];
