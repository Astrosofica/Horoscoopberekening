-- Koch is het enige huizensysteem (cursusbeleid).
-- Normaliseer eventuele oude of handmatig aangepaste rijen.

UPDATE horoscopes
SET house_system = 'K'
WHERE house_system IS NULL OR house_system <> 'K';
