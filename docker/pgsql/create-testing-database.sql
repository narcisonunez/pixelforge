SELECT 'CREATE DATABASE pixelforge_testing'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'pixelforge_testing')\gexec
