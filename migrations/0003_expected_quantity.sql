-- Quantité prévue (médiane) au moment de la saisie, pour afficher « 52 obtenus, 46 attendus ».
ALTER TABLE observations ADD COLUMN expected_quantity INTEGER;
