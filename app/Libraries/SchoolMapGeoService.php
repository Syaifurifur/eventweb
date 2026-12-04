<?php

namespace App\Libraries;

class SchoolMapGeoService
{
    public static function normalizeCityKey(string $city): string
    {
        $clean = strtoupper(trim($city));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/^(KOTA\s+ADMINISTRASI|KABUPATEN\s+ADMINISTRASI|KOTA\s+ADM\.?|KOTA|KABUPATEN|KAB\.?)\s+/u', '', $clean) ?? $clean;
        $clean = trim($clean, " \t\n\r\0\x0B.");

        $aliases = [
            'SOLO' => 'SURAKARTA',
            'KOTA SOLO' => 'SURAKARTA',
            'JOGJA' => 'YOGYAKARTA',
            'YOGYA' => 'YOGYAKARTA',
            'JAKARTA' => 'JAKARTA PUSAT',
            'DKI JAKARTA' => 'JAKARTA PUSAT',
            'JAKPUS' => 'JAKARTA PUSAT',
            'JAKTIM' => 'JAKARTA TIMUR',
            'JAKBAR' => 'JAKARTA BARAT',
            'JAKSEL' => 'JAKARTA SELATAN',
            'JAKUT' => 'JAKARTA UTARA',
            'TANGSEL' => 'TANGERANG SELATAN',
            'PURWOKERTO' => 'BANYUMAS',
            'CIKAMPEK' => 'KARAWANG',
            'CIKARANG' => 'BEKASI',
            'CIBITUNG' => 'BEKASI',
            'CILEBUT' => 'BOGOR',
            'BSD' => 'TANGERANG SELATAN',
            'PONDOK AREN' => 'TANGERANG SELATAN',
            'MARGONDA' => 'DEPOK',
            'CILEDUG' => 'TANGERANG',
        ];

        return $aliases[$clean] ?? $clean;
    }

    public static function normalizeDistrictKey(string $district): string
    {
        $clean = strtoupper(trim($district));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        $clean = preg_replace('/^(KECAMATAN|KEC\.?)\s+/u', '', $clean) ?? $clean;
        $clean = trim($clean, " \t\n\r\0\x0B.");

        // Normalize common spacing variants in national_schools (e.g. "TELUK JAMBE TIMUR" -> "TELUKJAMBE TIMUR")
        $clean = str_replace(['TELUK JAMBE', 'BANTAR GEBANG'], ['TELUKJAMBE', 'BANTARGEBANG'], $clean);

        return $clean;
    }

    public static function resolveInstitution(string $campusName): string
    {
        $u = strtoupper(trim($campusName));
        if ($u === '' || str_contains($u, 'WILAYAH')) {
            return 'EXCLUDED';
        }
        if (str_contains($u, 'UBSI') || preg_match('/\bBSI\b/', $u) === 1) {
            return 'UBSI';
        }
        if (str_contains($u, 'UNM') || str_contains($u, 'NUSA MANDIRI')) {
            return 'UNM';
        }
        if (str_contains($u, 'CYBER') || preg_match('/\bCU\b/', $u) === 1) {
            return 'CYBER';
        }

        return 'OTHER';
    }

    public static function institutionLabel(string $code): string
    {
        return match (strtoupper(trim($code))) {
            'UBSI' => 'UBSI',
            'UNM' => 'UNM',
            'CYBER' => 'Cyber University',
            'EXCLUDED' => 'Wilayah',
            default => 'Lainnya',
        };
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return round(6371.0 * $c, 2);
    }

    /**
     * Verified default address, coordinates, and Ring 1/Ring 2 coverage zones for all UBSI / UNM / Cyber University campuses.
     *
     * @return array{lat:float,lng:float,city:string,address:string,coverage_cities:string,coverage_districts:string}|null
     */
    public static function defaultCampusProfile(string $campusName): ?array
    {
        $upper = strtoupper(trim($campusName));
        if ($upper === '') {
            return null;
        }

        // Order specific brand prefixes before generic street/city matches
        $catalog = [
            'UNM KAMPUS JATIWARINGIN' => [
                'lat' => -6.2454,
                'lng' => 106.9061,
                'city' => 'JAKARTA TIMUR',
                'address' => 'Jl. Jatiwaringin Raya No.2, Cipinang Melayu, Kec. Makasar, Kota Jakarta Timur, DKI Jakarta 13620',
                'coverage_cities' => 'JAKARTA TIMUR, BEKASI',
                'coverage_districts' => 'MAKASAR, DUREN SAWIT, JATINEGARA, PONDOK GEDE',
            ],
            'UNM KAMPUS MARGONDA' => [
                'lat' => -6.3645,
                'lng' => 106.8342,
                'city' => 'DEPOK',
                'address' => 'Jl. Margonda Raya No.545, Pondok Cina, Kec. Beji, Kota Depok, Jawa Barat 16424',
                'coverage_cities' => 'DEPOK, JAKARTA SELATAN',
                'coverage_districts' => 'BEJI, SUKMAJAYA, CIMANGGIS, JAGAKARSA, PASAR MINGGU',
            ],
            'UNM KAMPUS RAWAMANGUN' => [
                'lat' => -6.1935,
                'lng' => 106.8835,
                'city' => 'JAKARTA TIMUR',
                'address' => 'Jl. Pemuda No.9, Rawamangun, Kec. Pulo Gadung, Kota Jakarta Timur, DKI Jakarta 13220',
                'coverage_cities' => 'JAKARTA TIMUR, JAKARTA PUSAT',
                'coverage_districts' => 'PULO GADUNG, MATRAMAN, CAKUNG, CEMPAKA PUTIH',
            ],
            'CYBER UNIVERSITY' => [
                'lat' => -6.3005,
                'lng' => 106.8277,
                'city' => 'JAKARTA SELATAN',
                'address' => 'Jl. TB Simatupang No.6, Tanjung Barat, Kec. Jagakarsa, Kota Jakarta Selatan, DKI Jakarta 12530',
                'coverage_cities' => 'JAKARTA SELATAN, DEPOK',
                'coverage_districts' => 'JAGAKARSA, PASAR MINGGU, CILANDAK, KRAMAT JATI, BEJI',
            ],
            'WILAYAH 1 JABODETABEK' => [
                'lat' => -6.1856,
                'lng' => 106.8433,
                'city' => 'JAKARTA PUSAT',
                'address' => 'Jl. Kramat Raya No.98, Kwitang, Kec. Senen, Kota Jakarta Pusat, DKI Jakarta 10450',
                'coverage_cities' => 'JAKARTA PUSAT, JAKARTA TIMUR, JAKARTA BARAT, JAKARTA SELATAN, JAKARTA UTARA, BEKASI, DEPOK, BOGOR, TANGERANG, TANGERANG SELATAN',
                'coverage_districts' => 'SENEN, MENTENG, GAMBIR, KEMAYORAN',
            ],
            'KRAMAT 98' => [
                'lat' => -6.1856,
                'lng' => 106.8433,
                'city' => 'JAKARTA PUSAT',
                'address' => 'Jl. Kramat Raya No.98, Kwitang, Kec. Senen, Kota Jakarta Pusat, DKI Jakarta 10450',
                'coverage_cities' => 'JAKARTA PUSAT, JAKARTA UTARA',
                'coverage_districts' => 'SENEN, MENTENG, JOHAR BARU, KEMAYORAN, GAMBIR, TANAH ABANG',
            ],
            'SALEMBA 45' => [
                'lat' => -6.1937,
                'lng' => 106.8492,
                'city' => 'JAKARTA PUSAT',
                'address' => 'Jl. Salemba Tengah No.45, Paseban, Kec. Senen, Kota Jakarta Pusat, DKI Jakarta 10440',
                'coverage_cities' => 'JAKARTA PUSAT, JAKARTA TIMUR',
                'coverage_districts' => 'SENEN, CEMPAKA PUTIH, MATRAMAN, JATINEGARA, TEBET',
            ],
            'DEWI SARTIKA' => [
                'lat' => -6.2602,
                'lng' => 106.8647,
                'city' => 'JAKARTA TIMUR',
                'address' => 'Jl. Dewi Sartika No.289, Cawang, Kec. Kramat Jati, Kota Jakarta Timur, DKI Jakarta 13630',
                'coverage_cities' => 'JAKARTA TIMUR, JAKARTA SELATAN',
                'coverage_districts' => 'KRAMAT JATI, PASAR REBO, CIRACAS, PANCORAN, TEBET, MAMPANG PRAPATAN',
            ],
            'PEMUDA' => [
                'lat' => -6.1927,
                'lng' => 106.8856,
                'city' => 'JAKARTA TIMUR',
                'address' => 'Jl. Kayu Jati V No.2, Rawamangun, Kec. Pulo Gadung, Kota Jakarta Timur, DKI Jakarta 13220',
                'coverage_cities' => 'JAKARTA TIMUR, JAKARTA UTARA',
                'coverage_districts' => 'PULO GADUNG, CAKUNG, KELAPA GADING, KOJA, CILINCING',
            ],
            'KALIMALANG' => [
                'lat' => -6.2495,
                'lng' => 106.9708,
                'city' => 'JAKARTA TIMUR',
                'address' => 'Jl. SMA Kapin No.292A, Pondok Kelapa, Kec. Duren Sawit, Kota Jakarta Timur, DKI Jakarta 13450',
                'coverage_cities' => 'JAKARTA TIMUR, BEKASI',
                'coverage_districts' => 'DUREN SAWIT, PONDOK GEDE, BEKASI BARAT, BEKASI SELATAN',
            ],
            'JATIWARINGIN' => [
                'lat' => -6.2654,
                'lng' => 106.9125,
                'city' => 'BEKASI',
                'address' => 'Jl. Raya Jatiwaringin No.18, Jaticempaka, Kec. Pondok Gede, Kota Bekasi, Jawa Barat 17411',
                'coverage_cities' => 'BEKASI, JAKARTA TIMUR',
                'coverage_districts' => 'PONDOK GEDE, PONDOK MELATI, JATIASIH, MAKASAR, DUREN SAWIT',
            ],
            'BEKASI CUT MUTIA' => [
                'lat' => -6.2456,
                'lng' => 107.0018,
                'city' => 'BEKASI',
                'address' => 'Jl. Cut Mutia No.88, Sepanjang Jaya, Kec. Rawalumbu, Kota Bekasi, Jawa Barat 17113',
                'coverage_cities' => 'BEKASI',
                'coverage_districts' => 'RAWALUMBU, BEKASI TIMUR, BEKASI SELATAN, MUSTIKA JAYA, BANTARGEBANG',
            ],
            'KALIABANG' => [
                'lat' => -6.2016,
                'lng' => 107.0124,
                'city' => 'BEKASI',
                'address' => 'Jl. Kaliabang Tengah No.8, Perwira, Kec. Bekasi Utara, Kota Bekasi, Jawa Barat 17122',
                'coverage_cities' => 'BEKASI',
                'coverage_districts' => 'BEKASI UTARA, MEDAN SATRIA, BABELAN, TARUMAJAYA',
            ],
            'CIBITUNG' => [
                'lat' => -6.2651,
                'lng' => 107.0875,
                'city' => 'BEKASI',
                'address' => 'Jl. KH. Ahmad No.8, Cibuntu, Kec. Cibitung, Kab. Bekasi, Jawa Barat 17530',
                'coverage_cities' => 'BEKASI',
                'coverage_districts' => 'CIBITUNG, TAMBUN SELATAN, TAMBUN UTARA, CIKARANG BARAT, SETU',
            ],
            'CIKARANG' => [
                'lat' => -6.2981,
                'lng' => 107.1486,
                'city' => 'BEKASI',
                'address' => 'Jl. Cibarusah No.168, Cikarang Square, Pasirsari, Kec. Cikarang Selatan, Kab. Bekasi, Jawa Barat 17530',
                'coverage_cities' => 'BEKASI',
                'coverage_districts' => 'CIKARANG SELATAN, CIKARANG PUSAT, CIKARANG UTARA, CIKARANG TIMUR, SERANG BARU, CIBARUSAH',
            ],
            'KARAWANG' => [
                'lat' => -6.3054,
                'lng' => 107.3025,
                'city' => 'KARAWANG',
                'address' => 'Jl. Banten No.1, Karangpawitan, Kec. Karawang Barat, Kab. Karawang, Jawa Barat 41351',
                'coverage_cities' => 'KARAWANG',
                'coverage_districts' => 'KARAWANG BARAT, KARAWANG TIMUR, TELUKJAMBE TIMUR, TELUKJAMBE BARAT, KLARI, RENGASDENGKLOK, RAWAMERTA',
            ],
            'CIKAMPEK' => [
                'lat' => -6.4041,
                'lng' => 107.4561,
                'city' => 'KARAWANG',
                'address' => 'Jl. Ir. Haji Juanda No.17, Sarimulya, Kec. Kotabaru, Kab. Karawang, Jawa Barat 41374',
                'coverage_cities' => 'KARAWANG, PURWAKARTA, SUBANG',
                'coverage_districts' => 'KOTABARU, CIKAMPEK, JATISARI, PURWASARI, TIRTAMULYA, BANYUSARI, BUNGURSARI',
            ],
            'FATMAWATI' => [
                'lat' => -6.3105,
                'lng' => 106.7955,
                'city' => 'JAKARTA SELATAN',
                'address' => 'Jl. RS. Fatmawati Raya No.24, Pondok Labu, Kec. Cilandak, Kota Jakarta Selatan, DKI Jakarta 12450',
                'coverage_cities' => 'JAKARTA SELATAN, DEPOK',
                'coverage_districts' => 'CILANDAK, KEBAYORAN BARU, KEBAYORAN LAMA, CINERE, LIMO',
            ],
            'CIPUTAT' => [
                'lat' => -6.3156,
                'lng' => 106.7468,
                'city' => 'TANGERANG SELATAN',
                'address' => 'Jl. Ir. H. Juanda No.39, Ciputat, Kota Tangerang Selatan, Banten 15412',
                'coverage_cities' => 'TANGERANG SELATAN, JAKARTA SELATAN',
                'coverage_districts' => 'CIPUTAT, CIPUTAT TIMUR, PAMULANG, PONDOK AREN, SETU',
            ],
            'BSD' => [
                'lat' => -6.3024,
                'lng' => 106.6645,
                'city' => 'TANGERANG SELATAN',
                'address' => 'BSD Sektor XIV Blok C1/1, Jl. Letnan Sutopo, Lengkong Gudang Timur, Kec. Serpong, Kota Tangerang Selatan, Banten 15311',
                'coverage_cities' => 'TANGERANG SELATAN, TANGERANG',
                'coverage_districts' => 'SERPONG, SERPONG UTARA, CISAUK, PAGEDANGAN, LEGOK, KELAPA DUA',
            ],
            'TANGERANG' => [
                'lat' => -6.1783,
                'lng' => 106.6319,
                'city' => 'TANGERANG',
                'address' => 'Jl. Gatot Subroto No.8, Cimone, Kec. Karawaci, Kota Tangerang, Banten 15114',
                'coverage_cities' => 'TANGERANG',
                'coverage_districts' => 'KARAWACI, TANGERANG, CIBODAS, JATIUWUNG, PERIUK, BATUCEPER, PASAR KEMIS, CIKUPA',
            ],
            'CILEDUG' => [
                'lat' => -6.2367,
                'lng' => 106.7097,
                'city' => 'TANGERANG',
                'address' => 'Jl. Ciledug Raya No.168, Ulujami, Kec. Pesanggrahan, Kota Jakarta Selatan, DKI Jakarta 12250',
                'coverage_cities' => 'TANGERANG, JAKARTA SELATAN, JAKARTA BARAT',
                'coverage_districts' => 'CILEDUG, LARANGAN, KARANG TENGAH, CIPONDOH, PESANGGRAHAN, KEMBANGAN',
            ],
            'SLIPI' => [
                'lat' => -6.1912,
                'lng' => 106.7988,
                'city' => 'JAKARTA BARAT',
                'address' => 'Jl. Kemanggisan Utama Raya, Slipi, Kec. Palmerah, Kota Jakarta Barat, DKI Jakarta 11480',
                'coverage_cities' => 'JAKARTA BARAT, JAKARTA PUSAT',
                'coverage_districts' => 'PALMERAH, GROGOL PETAMBURAN, KEBON JERUK, TAMBORA, TAMAN SARI, TANAH ABANG',
            ],
            'CENGKARENG' => [
                'lat' => -6.1436,
                'lng' => 106.7318,
                'city' => 'JAKARTA BARAT',
                'address' => 'Jl. Kamal Raya No.18, Cengkareng Timur, Kec. Cengkareng, Kota Jakarta Barat, DKI Jakarta 11730',
                'coverage_cities' => 'JAKARTA BARAT, JAKARTA UTARA, TANGERANG',
                'coverage_districts' => 'CENGKARENG, KALIDERES, PENJARINGAN, BENDA, KOSAMBI',
            ],
            'MARGONDA' => [
                'lat' => -6.3733,
                'lng' => 106.8322,
                'city' => 'DEPOK',
                'address' => 'Jl. Margonda Raya No.277d, Pondok Cina, Kec. Beji, Kota Depok, Jawa Barat 16424',
                'coverage_cities' => 'DEPOK',
                'coverage_districts' => 'BEJI, PANCORAN MAS, SUKMAJAYA, CILODONG, CIMANGGIS, TAPOS, SAWANGAN',
            ],
            'CILEBUT' => [
                'lat' => -6.5293,
                'lng' => 106.8012,
                'city' => 'BOGOR',
                'address' => 'Jl. Raya Cilebut Pesona Intiland No.3A, Kec. Tanah Sereal, Kota Bogor, Jawa Barat 16165',
                'coverage_cities' => 'BOGOR',
                'coverage_districts' => 'TANAH SEREAL, BOJONGGEDE, CIBINONG, SUKARAJA, TAJURHALANG, KEMANG',
            ],
            'BOGOR' => [
                'lat' => -6.5892,
                'lng' => 106.7932,
                'city' => 'BOGOR',
                'address' => 'Jl. Merdeka No.168, Ciwaringin, Kec. Bogor Tengah, Kota Bogor, Jawa Barat 16114',
                'coverage_cities' => 'BOGOR',
                'coverage_districts' => 'BOGOR TENGAH, BOGOR BARAT, BOGOR TIMUR, BOGOR SELATAN, BOGOR UTARA, DRAMAGA, CIOMAS',
            ],
            'SUKABUMI' => [
                'lat' => -6.9237,
                'lng' => 106.9287,
                'city' => 'SUKABUMI',
                'address' => 'Jl. Veteran II No.20A, Selabatu, Kec. Cikole, Kota Sukabumi, Jawa Barat 43114',
                'coverage_cities' => 'SUKABUMI, CIANJUR',
                'coverage_districts' => 'CIKOLE, WARUDOYONG, GUNUNGPUYUH, CITAMIANG, CIBEUREUM, BAROS, LEMBURSITU, CIBADAK, CISAAT',
            ],
            'TASIKMALAYA' => [
                'lat' => -7.3274,
                'lng' => 108.2207,
                'city' => 'TASIKMALAYA',
                'address' => 'Jl. Tanuwijaya No.4, Empangsari, Kec. Tawang, Kota Tasikmalaya, Jawa Barat 46113',
                'coverage_cities' => 'TASIKMALAYA, CIAMIS, BANJAR, GARUT, PANGANDARAN',
                'coverage_districts' => 'TAWANG, CIHIDEUNG, CIPEDES, INDIHIANG, KAWALU, MANGKUBUMI, SINGAPARNA, CIAWI',
            ],
            'TEGAL' => [
                'lat' => -6.8694,
                'lng' => 109.1402,
                'city' => 'TEGAL',
                'address' => 'Jl. Sipelem No.22, Kraton, Kec. Tegal Barat, Kota Tegal, Jawa Tengah 52112',
                'coverage_cities' => 'TEGAL, BREBES, PEMALANG',
                'coverage_districts' => 'TEGAL BARAT, TEGAL TIMUR, TEGAL SELATAN, MARGADANA, SLAWI, ADIWERNA, BREBES',
            ],
            'PURWOKERTO' => [
                'lat' => -7.4244,
                'lng' => 109.2396,
                'city' => 'BANYUMAS',
                'address' => 'Jl. DR. Bunyamin No.106, Pabuaran, Kec. Purwokerto Utara, Kab. Banyumas, Jawa Tengah 53122',
                'coverage_cities' => 'BANYUMAS, PURBALINGGA, CILACAP, BANJARNEGARA',
                'coverage_districts' => 'PURWOKERTO UTARA, PURWOKERTO SELATAN, PURWOKERTO BARAT, PURWOKERTO TIMUR, SOKARAJA, AJIBARANG, BANYUMAS',
            ],
            'YOGYAKARTA' => [
                'lat' => -7.7829,
                'lng' => 110.3671,
                'city' => 'SLEMAN',
                'address' => 'Jl. Ringroad Barat, Gamping Kidul, Ambarketawang, Kec. Gamping, Kab. Sleman, DIY 55184',
                'coverage_cities' => 'YOGYAKARTA, SLEMAN, BANTUL, KULON PROGO, GUNUNGKIDUL',
                'coverage_districts' => 'GAMPING, MLATI, DEPOK, SLEMAN, KASIHAN, GONDOKUSUMAN, UMBULHARJO, TEGALREJO',
            ],
            'SOLO' => [
                'lat' => -7.5666,
                'lng' => 110.8167,
                'city' => 'SURAKARTA',
                'address' => 'Jl. Letjen Sutoyo No.43, Cengklik, Nusukan, Kec. Banjarsari, Kota Surakarta, Jawa Tengah 57135',
                'coverage_cities' => 'SURAKARTA, SUKOHARJO, KARANGANYAR, SRAGEN, BOYOLALI, KLATEN, WONOGIRI',
                'coverage_districts' => 'BANJARSARI, JEBRES, LAWEYAN, PASAR KLIWON, SERENGAN, KARTASURA, COLOMADU, GROGOL',
            ],
            'PONTIANAK' => [
                'lat' => -0.0263,
                'lng' => 109.3425,
                'city' => 'PONTIANAK',
                'address' => 'Jl. Abdul Rahman Saleh No.18, Bangka Belitung Laut, Kec. Pontianak Tenggara, Kota Pontianak, Kalimantan Barat 78124',
                'coverage_cities' => 'PONTIANAK, KUBU RAYA, MEMPAWAH, SINGKAWANG, SAMBAS',
                'coverage_districts' => 'PONTIANAK TENGGARA, PONTIANAK SELATAN, PONTIANAK KOTA, PONTIANAK BARAT, PONTIANAK TIMUR, PONTIANAK UTARA, SUNGAI RAYA',
            ],
        ];

        foreach ($catalog as $needle => $profile) {
            if (str_contains($upper, $needle)) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * Merge saved campus DB attributes with curated default campus catalog.
     *
     * @param array<string,mixed> $campusRow
     * @return array{lat:float|null,lng:float|null,city:string,address:string,coverage_cities:string,coverage_districts:string}
     */
    public static function resolveCampusProfile(array $campusRow): array
    {
        $default = self::defaultCampusProfile((string) ($campusRow['name'] ?? ''));

        $city = trim((string) ($campusRow['city'] ?? ''));
        if ($city === '' && $default !== null) {
            $city = $default['city'];
        }

        $address = trim((string) ($campusRow['address'] ?? ''));
        if ($address === '' && $default !== null) {
            $address = $default['address'];
        }

        $coverageCities = trim((string) ($campusRow['coverage_cities'] ?? ''));
        if ($coverageCities === '' && $default !== null) {
            $coverageCities = $default['coverage_cities'];
        }
        if ($coverageCities === '' && $city !== '') {
            $coverageCities = $city;
        }

        $coverageDistricts = trim((string) ($campusRow['coverage_districts'] ?? ''));
        if ($coverageDistricts === '' && $default !== null) {
            $coverageDistricts = $default['coverage_districts'];
        }

        $lat = is_numeric($campusRow['latitude'] ?? null) ? (float) $campusRow['latitude'] : ($default['lat'] ?? null);
        $lng = is_numeric($campusRow['longitude'] ?? null) ? (float) $campusRow['longitude'] : ($default['lng'] ?? null);
        if (($lat === null || $lng === null) && $city !== '') {
            $fallbackCity = self::cityCoordinates($city);
            if ($fallbackCity !== null) {
                $lat = $fallbackCity['lat'];
                $lng = $fallbackCity['lng'];
            }
        }

        return [
            'lat' => $lat,
            'lng' => $lng,
            'city' => $city,
            'address' => $address,
            'coverage_cities' => $coverageCities,
            'coverage_districts' => $coverageDistricts,
        ];
    }

    /**
     * Approximate real-world coordinates for UBSI / UNM / Cyber University campuses.
     *
     * @return array{lat:float,lng:float,city:string}|null
     */
    public static function campusCoordinates(string $campusName): ?array
    {
        $profile = self::defaultCampusProfile($campusName);
        if ($profile === null) {
            return null;
        }

        return [
            'lat' => $profile['lat'],
            'lng' => $profile['lng'],
            'city' => $profile['city'],
        ];
    }

    /**
     * Approximate centroid coordinates for 120+ Indonesian cities/regencies.
     *
     * @return array{lat:float,lng:float}|null
     */
    public static function cityCoordinates(string $cityRaw): ?array
    {
        $key = self::normalizeCityKey($cityRaw);
        if ($key === '') {
            return null;
        }

        static $table = [
            // DKI Jakarta
            'JAKARTA PUSAT' => ['lat' => -6.1805, 'lng' => 106.8284],
            'JAKARTA UTARA' => ['lat' => -6.1214, 'lng' => 106.8962],
            'JAKARTA BARAT' => ['lat' => -6.1674, 'lng' => 106.7637],
            'JAKARTA SELATAN' => ['lat' => -6.2615, 'lng' => 106.8106],
            'JAKARTA TIMUR' => ['lat' => -6.2250, 'lng' => 106.9004],
            'KEPULAUAN SERIBU' => ['lat' => -5.7985, 'lng' => 106.5071],

            // Banten
            'TANGERANG' => ['lat' => -6.1702, 'lng' => 106.6403],
            'TANGERANG SELATAN' => ['lat' => -6.2886, 'lng' => 106.7179],
            'SERANG' => ['lat' => -6.1104, 'lng' => 106.1640],
            'CILEGON' => ['lat' => -6.0023, 'lng' => 106.0112],
            'PANDEGLANG' => ['lat' => -6.3084, 'lng' => 106.1066],
            'LEBAK' => ['lat' => -6.5644, 'lng' => 106.2522],

            // Jawa Barat
            'BEKASI' => ['lat' => -6.2383, 'lng' => 106.9756],
            'DEPOK' => ['lat' => -6.4025, 'lng' => 106.7942],
            'BOGOR' => ['lat' => -6.5971, 'lng' => 106.8060],
            'KARAWANG' => ['lat' => -6.3227, 'lng' => 107.3376],
            'PURWAKARTA' => ['lat' => -6.5569, 'lng' => 107.4439],
            'SUBANG' => ['lat' => -6.5715, 'lng' => 107.7587],
            'SUKABUMI' => ['lat' => -6.9277, 'lng' => 106.9300],
            'CIANJUR' => ['lat' => -6.8206, 'lng' => 107.1424],
            'BANDUNG' => ['lat' => -6.9175, 'lng' => 107.6191],
            'BANDUNG BARAT' => ['lat' => -6.8652, 'lng' => 107.4912],
            'CIMAHI' => ['lat' => -6.8722, 'lng' => 107.5425],
            'SUMEDANG' => ['lat' => -6.8586, 'lng' => 107.9211],
            'GARUT' => ['lat' => -7.2279, 'lng' => 107.9087],
            'TASIKMALAYA' => ['lat' => -7.3506, 'lng' => 108.2172],
            'CIAMIS' => ['lat' => -7.3264, 'lng' => 108.3536],
            'BANJAR' => ['lat' => -7.3705, 'lng' => 108.5342],
            'PANGANDARAN' => ['lat' => -7.6152, 'lng' => 108.4988],
            'KUNINGAN' => ['lat' => -6.9762, 'lng' => 108.4831],
            'CIREBON' => ['lat' => -6.7320, 'lng' => 108.5523],
            'MAJALENGKA' => ['lat' => -6.8364, 'lng' => 108.2278],
            'INDRAMAYU' => ['lat' => -6.3275, 'lng' => 108.3249],

            // Jawa Tengah & DIY
            'TEGAL' => ['lat' => -6.8694, 'lng' => 109.1402],
            'BREBES' => ['lat' => -6.8706, 'lng' => 109.0367],
            'PEMALANG' => ['lat' => -6.8906, 'lng' => 109.3806],
            'PEKALONGAN' => ['lat' => -6.8898, 'lng' => 109.6746],
            'BATANG' => ['lat' => -6.9089, 'lng' => 109.7289],
            'BANYUMAS' => ['lat' => -7.4314, 'lng' => 109.2478],
            'CILACAP' => ['lat' => -7.7188, 'lng' => 109.0154],
            'PURBALINGGA' => ['lat' => -7.3908, 'lng' => 109.3636],
            'BANJARNEGARA' => ['lat' => -7.3986, 'lng' => 109.6969],
            'KEBUMEN' => ['lat' => -7.6689, 'lng' => 109.6531],
            'PURWOREJO' => ['lat' => -7.7131, 'lng' => 110.0083],
            'WONOSOBO' => ['lat' => -7.3631, 'lng' => 109.9006],
            'TEMANGGUNG' => ['lat' => -7.3164, 'lng' => 110.1742],
            'MAGELANG' => ['lat' => -7.4797, 'lng' => 110.2177],
            'KENDAL' => ['lat' => -6.9258, 'lng' => 110.2036],
            'SEMARANG' => ['lat' => -6.9667, 'lng' => 110.4167],
            'SALATIGA' => ['lat' => -7.3305, 'lng' => 110.5084],
            'UNGARAN' => ['lat' => -7.1397, 'lng' => 110.4050],
            'DEMAK' => ['lat' => -6.8944, 'lng' => 110.6378],
            'KUDUS' => ['lat' => -6.8048, 'lng' => 110.8405],
            'JEPARA' => ['lat' => -6.5887, 'lng' => 110.6684],
            'PATI' => ['lat' => -6.7558, 'lng' => 111.0381],
            'REMBANG' => ['lat' => -6.7086, 'lng' => 111.3419],
            'GROBOGAN' => ['lat' => -7.0281, 'lng' => 110.9219],
            'BLORA' => ['lat' => -6.9697, 'lng' => 111.4189],
            'SURAKARTA' => ['lat' => -7.5755, 'lng' => 110.8243],
            'SUKOHARJO' => ['lat' => -7.6836, 'lng' => 110.8369],
            'KARANGANYAR' => ['lat' => -7.5961, 'lng' => 110.9506],
            'SRAGEN' => ['lat' => -7.4264, 'lng' => 111.0222],
            'WONOGIRI' => ['lat' => -7.8147, 'lng' => 110.9261],
            'KLATEN' => ['lat' => -7.7058, 'lng' => 110.6064],
            'BOYOLALI' => ['lat' => -7.5333, 'lng' => 110.5958],
            'YOGYAKARTA' => ['lat' => -7.7956, 'lng' => 110.3695],
            'SLEMAN' => ['lat' => -7.7161, 'lng' => 110.3556],
            'BANTUL' => ['lat' => -7.8878, 'lng' => 110.3289],
            'KULON PROGO' => ['lat' => -7.8264, 'lng' => 110.1642],
            'GUNUNGKIDUL' => ['lat' => -7.9667, 'lng' => 110.6025],

            // Jawa Timur
            'SURABAYA' => ['lat' => -7.2575, 'lng' => 112.7521],
            'SIDOARJO' => ['lat' => -7.4478, 'lng' => 112.7183],
            'GRESIK' => ['lat' => -7.1567, 'lng' => 112.6555],
            'MALANG' => ['lat' => -7.9666, 'lng' => 112.6326],
            'BATU' => ['lat' => -7.8671, 'lng' => 112.5239],
            'JEMBER' => ['lat' => -8.1724, 'lng' => 113.7007],
            'BANYUWANGI' => ['lat' => -8.2192, 'lng' => 114.3691],
            'KEDIRI' => ['lat' => -7.8480, 'lng' => 112.0178],
            'MADIUN' => ['lat' => -7.6298, 'lng' => 111.5239],
            'MOJOKERTO' => ['lat' => -7.4705, 'lng' => 112.4401],
            'PASURUAN' => ['lat' => -7.6453, 'lng' => 112.9075],
            'PROBOLINGGO' => ['lat' => -7.7543, 'lng' => 113.2159],
            'SUMENEP' => ['lat' => -7.0084, 'lng' => 113.8586],
            'PAMEKASAN' => ['lat' => -7.1568, 'lng' => 113.4746],

            // Kalimantan Barat (UBSI Pontianak & sekitar)
            'PONTIANAK' => ['lat' => -0.0263, 'lng' => 109.3425],
            'KUBU RAYA' => ['lat' => -0.1419, 'lng' => 109.4064],
            'MEMPAWAH' => ['lat' => 0.3547, 'lng' => 108.9606],
            'SINGKAWANG' => ['lat' => 0.9092, 'lng' => 108.9847],
            'SAMBAS' => ['lat' => 1.3622, 'lng' => 109.3039],
            'SANGGAU' => ['lat' => 0.1231, 'lng' => 110.5944],
            'SINTANG' => ['lat' => 0.0681, 'lng' => 111.4981],
            'KETAPANG' => ['lat' => -1.8397, 'lng' => 109.9739],
            'LANDAK' => ['lat' => 0.4222, 'lng' => 109.9531],
            'BENGKAYANG' => ['lat' => 0.8222, 'lng' => 109.4858],
            'KAPUAS HULU' => ['lat' => 0.8581, 'lng' => 112.9275],
            'SEKADAU' => ['lat' => 0.0156, 'lng' => 110.8969],
            'MELAWI' => ['lat' => -0.3408, 'lng' => 111.7483],
            'KAYONG UTARA' => ['lat' => -1.2425, 'lng' => 109.9564],

            // Sumatera, Bali, NTB, Sulawesi, Kalimantan lainnya
            'MEDAN' => ['lat' => 3.5952, 'lng' => 98.6722],
            'DELI SERDANG' => ['lat' => 3.4944, 'lng' => 98.8178],
            'PALEMBANG' => ['lat' => -2.9761, 'lng' => 104.7754],
            'BANDAR LAMPUNG' => ['lat' => -5.3971, 'lng' => 105.2668],
            'LAMPUNG SELATAN' => ['lat' => -5.7364, 'lng' => 105.5919],
            'PADANG' => ['lat' => -0.9471, 'lng' => 100.4172],
            'PEKANBARU' => ['lat' => 0.5071, 'lng' => 101.4478],
            'BATAM' => ['lat' => 1.0456, 'lng' => 104.0305],
            'JAMBI' => ['lat' => -1.6101, 'lng' => 103.6131],
            'BENGKULU' => ['lat' => -3.7928, 'lng' => 102.2608],
            'BANDA ACEH' => ['lat' => 5.5483, 'lng' => 95.3238],
            'DENPASAR' => ['lat' => -8.6705, 'lng' => 115.2126],
            'BADUNG' => ['lat' => -8.5819, 'lng' => 115.1770],
            'LOMBOK TIMUR' => ['lat' => -8.6500, 'lng' => 116.5333],
            'LOMBOK TENGAH' => ['lat' => -8.7042, 'lng' => 116.2708],
            'MATARAM' => ['lat' => -8.5833, 'lng' => 116.1167],
            'MAKASSAR' => ['lat' => -5.1477, 'lng' => 119.4327],
            'MANADO' => ['lat' => 1.4748, 'lng' => 124.8421],
            'BALIKPAPAN' => ['lat' => -1.2379, 'lng' => 116.8529],
            'SAMARINDA' => ['lat' => -0.5022, 'lng' => 117.1536],
            'BANJARMASIN' => ['lat' => -3.3194, 'lng' => 114.5908],
        ];

        if (isset($table[$key])) {
            return $table[$key];
        }

        // Prefix/substring match for variants like "ADM. JAKARTA TIMUR" or "KOTA YOGYAKARTA"
        foreach ($table as $candidate => $coord) {
            if (str_contains($key, $candidate)) {
                return $coord;
            }
        }

        return null;
    }

    /**
     * Resolve map coordinates for a school row with deterministic spread when city-level fallback is used.
     *
     * @param array<string,mixed> $school
     * @param array<string,mixed>|null $nationalRow
     * @param array{lat:float,lng:float,city:string}|null $campusCoord
     * @return array{lat:float,lng:float,precision:string,resolved_city:string,district:string,subdistrict:string,address:string}
     */
    public static function resolveSchoolPoint(array $school, ?array $nationalRow, ?array $campusCoord): array
    {
        $resolvedCity = trim((string) (($school['city'] ?? '') ?: ($nationalRow['city'] ?? '')));
        $district = trim((string) ($nationalRow['district'] ?? ''));
        $subdistrict = trim((string) ($nationalRow['subdistrict'] ?? ''));
        $address = trim((string) ($nationalRow['address'] ?? ''));

        $rawLat = $school['latitude'] ?? null;
        $rawLng = $school['longitude'] ?? null;
        if (is_numeric($rawLat) && is_numeric($rawLng)) {
            $lat = (float) $rawLat;
            $lng = (float) $rawLng;
            if ($lat >= -90.0 && $lat <= 90.0 && $lng >= -180.0 && $lng <= 180.0 && ($lat !== 0.0 || $lng !== 0.0)) {
                return [
                    'lat' => $lat,
                    'lng' => $lng,
                    'precision' => 'exact',
                    'resolved_city' => $resolvedCity,
                    'district' => $district,
                    'subdistrict' => $subdistrict,
                    'address' => $address,
                ];
            }
        }

        // Fall back to national_schools GPS or kecamatan centroid if available
        $natLatRaw = $nationalRow['latitude'] ?? null;
        $natLngRaw = $nationalRow['longitude'] ?? null;
        if (is_numeric($natLatRaw) && is_numeric($natLngRaw)) {
            $natLat = (float) $natLatRaw;
            $natLng = (float) $natLngRaw;
            if ($natLat >= -11.5 && $natLat <= 6.5 && $natLng >= 94.5 && $natLng <= 141.5 && ($natLat !== 0.0 || $natLng !== 0.0)) {
                $natPrecision = trim((string) ($nationalRow['geo_precision'] ?? ''));
                if ($natPrecision === 'exact') {
                    return [
                        'lat' => $natLat,
                        'lng' => $natLng,
                        'precision' => 'exact',
                        'resolved_city' => $resolvedCity,
                        'district' => $district,
                        'subdistrict' => $subdistrict,
                        'address' => $address,
                    ];
                }

                // Deterministic micro-offset inside the kecamatan so same-district pins don't overlap identically
                $seedDist = ($district !== '' ? $district . '|' : '') . ($school['npsn'] ?? '') . '|' . ($school['id'] ?? '0');
                $angleD = ((crc32('dlat:' . $seedDist) % 3600) / 3600.0) * 2.0 * M_PI;
                $radiusD = 0.002 + ((crc32('dlng:' . $seedDist) % 1000) / 1000.0) * 0.006;

                return [
                    'lat' => round($natLat + sin($angleD) * $radiusD, 6),
                    'lng' => round($natLng + cos($angleD) * $radiusD, 6),
                    'precision' => 'district',
                    'resolved_city' => $resolvedCity,
                    'district' => $district,
                    'subdistrict' => $subdistrict,
                    'address' => $address,
                ];
            }
        }

        $cityCoord = $resolvedCity !== '' ? self::cityCoordinates($resolvedCity) : null;
        $precision = 'city';
        if ($cityCoord === null && $campusCoord !== null) {
            $cityCoord = ['lat' => $campusCoord['lat'], 'lng' => $campusCoord['lng']];
            $precision = 'campus';
            if ($resolvedCity === '') {
                $resolvedCity = $campusCoord['city'];
            }
        }
        if ($cityCoord === null) {
            $cityCoord = ['lat' => -6.2088, 'lng' => 106.8456];
            $precision = 'fallback';
        }

        // Deterministic micro-offset grouped by kecamatan/district so markers in the same city remain clickable
        $seed = ($district !== '' ? $district . '|' : '') . ($school['npsn'] ?? '') . '|' . ($school['id'] ?? '0');
        $hashA = crc32('lat:' . $seed);
        $hashB = crc32('lng:' . $seed);
        $angle = (($hashA % 3600) / 3600.0) * 2.0 * M_PI;
        $radius = 0.008 + (($hashB % 1000) / 1000.0) * 0.038;

        return [
            'lat' => round($cityCoord['lat'] + sin($angle) * $radius, 6),
            'lng' => round($cityCoord['lng'] + cos($angle) * $radius, 6),
            'precision' => $precision,
            'resolved_city' => $resolvedCity,
            'district' => $district,
            'subdistrict' => $subdistrict,
            'address' => $address,
        ];
    }

    /**
     * Geocode an Indonesian school address on demand via OpenStreetMap Nominatim.
     *
     * @return array{lat:float,lng:float}|null
     */
    public static function geocodeAddressViaNominatim(string $query): ?array
    {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=id&q=' . rawurlencode($query);
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 6,
                'header' => "User-Agent: EventHub-BSI-SchoolMap/1.0\r\nAccept: application/json\r\n",
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || ! isset($decoded[0]['lat'], $decoded[0]['lon'])) {
            return null;
        }

        $lat = (float) $decoded[0]['lat'];
        $lng = (float) $decoded[0]['lon'];
        if ($lat < -12.0 || $lat > 7.0 || $lng < 94.0 || $lng > 142.0) {
            return null;
        }

        return ['lat' => round($lat, 7), 'lng' => round($lng, 7)];
    }
}
