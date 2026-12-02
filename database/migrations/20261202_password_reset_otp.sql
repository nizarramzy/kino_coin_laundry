BEGIN;

CREATE TABLE IF NOT EXISTS public.password_reset_otp (
    id_pelanggan INTEGER PRIMARY KEY
        REFERENCES public.pelanggan(id_pelanggan) ON DELETE CASCADE,
    otp_hash VARCHAR(255) NOT NULL,
    requested_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMPTZ NOT NULL,
    attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts BETWEEN 0 AND 5)
);

COMMIT;
