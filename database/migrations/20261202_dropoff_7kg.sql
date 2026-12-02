-- Penyesuaian standar kapasitas layanan Cuci Kering Drop Off menjadi 7 kg per load/mesin.
BEGIN;

UPDATE public.layanan
SET berat_standar = 7.00,
    harga = 20000,
    jumlah_koin = 0,
    aktif = TRUE
WHERE LOWER(BTRIM(nama_layanan)) = 'cuci kering drop off';

COMMIT;
