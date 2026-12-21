-- Ce que l'open data ne publie pas, posé à la main pour que chaque page
-- publique ait de quoi se rendre : géographie, élections, contenu éditorial.
--
-- Joué par tests/donnees/fabriquer.sh sur une base fraîchement synchronisée,
-- AVANT l'extraction. Rien ici ne prétend reproduire la production : les
-- textes éditoriaux sont des gabarits, les résultats électoraux des ordres de
-- grandeur plausibles, et le tout est à remplacer par un extrait de la base de
-- production le jour où l'on en aura un (cf. tests/donnees/README.md).

SET NAMES utf8mb4;

-- Départements : un par code présent chez les députés, slug fabriqué, sauf les
-- cinq que le legacy écrit autrement (CLAUDE.md, « deux jeux de slugs »).
INSERT INTO departement (code, nom, slug, region)
SELECT d.departement_code, MIN(d.departement_nom), MIN(d.dpt_slug), MIN(d.region)
FROM depute d
WHERE d.dpt_slug IS NOT NULL AND d.departement_code IS NOT NULL
GROUP BY d.departement_code;

UPDATE departement SET slug = 'francais-de-letranger' WHERE code = '099';
UPDATE departement SET slug = 'cote-dor-21' WHERE code = '21';
UPDATE departement SET slug = 'cotes-darmor-22' WHERE code = '22';
UPDATE departement SET slug = 'val-doise-95' WHERE code = '95';
UPDATE departement SET slug = 'saint-barthelemy-et-saint-martin' WHERE code = '977';
-- L'article porte son espace final quand il en faut un (CLAUDE.md).
UPDATE departement SET libelle_de = 'de la ', libelle_dans = 'en ' WHERE code = '31';
UPDATE departement SET libelle_de = 'de ', libelle_dans = 'à ' WHERE code = '75';
UPDATE departement SET libelle_de = 'de la ', libelle_dans = 'en ' WHERE code = '2A';

-- Ce que l'import des mandats ferait avec la table remplie.
UPDATE depute d JOIN departement dep ON dep.code = d.departement_code
SET d.dpt_slug = dep.slug
WHERE d.dpt_slug IS NOT NULL;

-- Communes. Ajaccio garde le code INSEE en minuscules de la base d'origine
-- (CLAUDE.md, « la Corse n'a pas la même casse »).
INSERT INTO commune (departement_id, code_insee, nom, slug, population, code_postal, maire_prenom, maire_nom, maire_civilite, nom_de)
SELECT id, '31555', 'Toulouse', 'toulouse', 504078, '31000', 'Jean-Luc', 'Moudenc', 'M', 'de Toulouse' FROM departement WHERE code = '31'
UNION ALL SELECT id, '31149', 'Colomiers', 'colomiers', 39968, '31770', NULL, NULL, NULL, 'de Colomiers' FROM departement WHERE code = '31'
UNION ALL SELECT id, '31069', 'Blagnac', 'blagnac', 25525, '31700', NULL, NULL, NULL, 'de Blagnac' FROM departement WHERE code = '31'
UNION ALL SELECT id, '75056', 'Paris', 'paris', 2113705, '75000', NULL, NULL, NULL, 'de Paris' FROM departement WHERE code = '75'
UNION ALL SELECT id, '2a004', 'Ajaccio', 'ajaccio', 73745, '20000', NULL, NULL, NULL, 'd''Ajaccio' FROM departement WHERE code = '2A';

INSERT INTO commune_circonscription (commune_id, circonscription)
SELECT c.id, n.circo FROM commune c
JOIN (SELECT 1 AS circo UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 9) n
WHERE c.code_insee = '31555'
UNION ALL SELECT id, 5 FROM commune WHERE code_insee = '31149'
UNION ALL SELECT id, 5 FROM commune WHERE code_insee = '31069'
UNION ALL SELECT id, 1 FROM commune WHERE code_insee = '2a004';

INSERT INTO commune_adjacente (commune_id, adjacente_id)
SELECT t.id, v.id FROM commune t JOIN commune v ON v.code_insee IN ('31149', '31069') WHERE t.code_insee = '31555'
UNION ALL SELECT v.id, t.id FROM commune t JOIN commune v ON v.code_insee IN ('31149', '31069') WHERE t.code_insee = '31555';

-- Catalogue des élections (identifiants de la table elect_libelle d'origine).
INSERT INTO election (identifiant, slug, libelle, libelle_abrege, annee, date_tour1, date_tour2, candidats, url_resultats) VALUES
(1, 'regionales-2021', 'Élections régionales', 'Régionales', 2021, '2021-06-20', '2021-06-27', 1, NULL),
(2, 'departementales-2021', 'Élections départementales', 'Départementales', 2021, '2021-06-20', '2021-06-27', 1, NULL),
(3, 'presidentielle-2022', 'Élection présidentielle', 'Présidentielle', 2022, '2022-04-10', '2022-04-24', 0, NULL),
(4, 'legislatives-2022', 'Élections législatives', 'Législatives', 2022, '2022-06-12', '2022-06-19', 1, NULL),
(5, 'europeennes-2024', 'Élections européennes', 'Européennes', 2024, '2024-06-09', NULL, 1, NULL),
(6, 'legislatives-2024', 'Élections législatives', 'Législatives', 2024, '2024-06-30', '2024-07-07', 1, NULL),
(7, 'municipales-2026', 'Élections municipales', 'Municipales', 2026, '2026-03-15', '2026-03-22', 1, NULL);

-- Deux députés de Haute-Garonne candidats aux municipales de Toulouse.
INSERT INTO candidature (depute_id, election_id, district, position, nuance, candidat, visible, second_tour, elu, lien, source, ordre_saisie)
SELECT d.id, e.id, '31555', 'Tête de liste', NULL, 1, 1, 1, 0, NULL, NULL, 1
FROM depute d, election e WHERE d.slug = 'francois-piquemal' AND e.slug = 'municipales-2026'
UNION ALL
SELECT d.id, e.id, '31', 'Tête de liste', NULL, 1, 1, 1, 1, NULL, NULL, 2
FROM depute d, election e WHERE d.slug = 'hadrien-clouet' AND e.slug = 'legislatives-2024';

-- Résultats à Toulouse et dans sa 1re circonscription.
INSERT INTO resultat_legislative (annee, tour, code_insee, code_departement, circonscription, candidat, nom, prenom, sexe, nuance, voix, inscrits, abstentions, votants, blancs, nuls, exprimes) VALUES
(2024, 1, '31555', '31', 1, '1', 'CLOUET', 'Hadrien', 'M', 'UG', 24120, 70310, 22012, 48298, 702, 310, 47286),
(2024, 1, '31555', '31', 1, '2', 'MOREAU', 'Lucie', 'F', 'ENS', 11204, 70310, 22012, 48298, 702, 310, 47286),
(2024, 1, '31555', '31', 1, '3', 'GARNIER', 'Paul', 'M', 'RN', 11962, 70310, 22012, 48298, 702, 310, 47286);

INSERT INTO resultat_presidentielle (annee, code_insee, candidat, voix, part, votants, abstention_part) VALUES
(2022, '31555', 'MACRON', 154810, 64.20, 249610, 24.10),
(2022, '31555', 'LE PEN', 86320, 35.80, 249610, 24.10);

INSERT INTO liste_europeenne (annee, numero, nom, tete_de_liste, parti) VALUES
(2024, 3, 'La France insoumise', 'Manon Aubry', 'LFI'),
(2024, 5, 'La France revient !', 'Jordan Bardella', 'RN'),
(2024, 27, 'Réveiller l''Europe', 'Raphaël Glucksmann', 'PS');
INSERT INTO resultat_europeenne (annee, code_insee, numero_liste, part) VALUES
(2024, '31555', 3, 22.10), (2024, '31555', 5, 17.40), (2024, '31555', 27, 18.90);

INSERT INTO participation_circonscription (annee, code_departement, circonscription, tour, inscrits, abstentions, votants, blancs, nuls, exprimes) VALUES
(2024, '31', 1, 1, 92410, 28110, 64300, 920, 410, 62970);
INSERT INTO resultat_circonscription (annee, code_departement, circonscription, tour, nuance, candidat, nom, prenom, sexe, voix, part_inscrits, part_exprimes, elu) VALUES
(2024, '31', 1, 1, 'UG', 'Hadrien CLOUET', 'CLOUET', 'Hadrien', 'M', 32010, 34.64, 50.83, 1),
(2024, '31', 1, 1, 'RN', 'Paul GARNIER', 'GARNIER', 'Paul', 'M', 15870, 17.17, 25.20, 0),
(2024, '31', 1, 1, 'ENS', 'Lucie MOREAU', 'MOREAU', 'Lucie', 'F', 15090, 16.33, 23.97, 0);

INSERT INTO municipale_participation (tour, code_commune, inscrits, abstentions, votants, blancs, nuls, exprimes, pct_saisis, pourvu) VALUES
(1, '31555', 296000, 130240, 165760, 1900, 1100, 162760, 100.00, 'non'),
(2, '31555', 296000, 121360, 174640, 1600, 900, 172140, 100.00, 'oui');
INSERT INTO municipale_resultat (tour, code_commune, numero_panneau, libelle_liste, voix, rapport_inscrits, rapport_exprimes, code_nuance, sexe, nom, prenom, sieges, qualifiee, situation, fusion_role, fusion_tete) VALUES
(1, '31555', 1, 'Toulouse ensemble', 61850, 20.90, 38.00, 'LDVD', 'M', 'MOUDENC', 'Jean-Luc', NULL, 1, NULL, NULL, NULL),
(1, '31555', 2, 'Demain Toulouse', 52080, 17.59, 32.00, 'LFI', 'M', 'PIQUEMAL', 'François', NULL, 1, NULL, NULL, NULL),
(2, '31555', 1, 'Toulouse ensemble', 89510, 30.24, 52.00, 'LDVD', 'M', 'MOUDENC', 'Jean-Luc', 41, NULL, NULL, NULL, NULL),
(2, '31555', 2, 'Demain Toulouse', 82630, 27.92, 48.00, 'LFI', 'M', 'PIQUEMAL', 'François', 28, NULL, NULL, NULL, NULL);

-- Contenu éditorial : une rubrique, un décryptage publié sur un scrutin gardé
-- par l'extraction (le droit à l'aide à mourir), son explication de vote.
INSERT INTO utilisateur (identifiant, nom, email, roles, mot_de_passe, cree_le) VALUES
('redaction', 'La rédaction', NULL, '["ROLE_WRITER"]', '!', '2026-01-01 00:00:00');
INSERT INTO categorie (name, slug, libelle) VALUES ('Société', 'societe', 'Les votes sur les questions de société.');
INSERT INTO lecture (name) VALUES ('Lecture définitive');
INSERT INTO decryptage (categorie_id, lecture_id, scrutin_id, legislature, vote_numero, vote_id, title, slug, description, state, created_at, modified_at, auteur_id)
SELECT c.id, l.id, s.id, 17, 8280, s.uid, 'Aide à mourir', 'aide-a-mourir',
       '<p>Gabarit de décryptage pour les tests : la proposition de loi crée un droit à l''aide à mourir.</p>',
       'published', '2026-07-16 10:00:00', '2026-07-16 10:00:00', u.id
FROM scrutin s, categorie c, lecture l, utilisateur u
WHERE s.numero = 8280 AND s.legislature = 17 AND c.slug = 'societe' AND u.identifiant = 'redaction';

INSERT INTO explication (scrutin_id, depute_id, texte, publiee, created_at, modified_at)
SELECT s.id, d.id, 'Gabarit d''explication de vote pour les tests.', 1, '2026-07-16 12:00:00', '2026-07-16 12:00:00'
FROM scrutin s JOIN vote v ON v.scrutin_id = s.id JOIN depute d ON d.id = v.depute_id
WHERE s.numero = 8280 AND s.legislature = 17 AND d.slug = 'hadrien-clouet'
LIMIT 1;

INSERT INTO categorie_article (nom, slug) VALUES ('Actualité politique', 'actualite-politique');
INSERT INTO article (categorie_id, titre, slug, corps, auteur, etat, image_nom, cree_le, modifie_le)
SELECT id, 'Gabarit d''article', 'gabarit-darticle', '<p>Article de test.</p>', 'La rédaction', 'published', NULL, '2026-11-02 09:00:00', '2026-11-02 09:00:00'
FROM categorie_article WHERE slug = 'actualite-politique';

INSERT INTO faq_categorie (nom, slug, ordre) VALUES ('Datan', 'datan', 1);
INSERT INTO faq_post (categorie_id, question, slug, reponse, etat, ordre, cree_le, modifie_le)
SELECT id, 'Qu''est-ce que Datan ?', 'quest-ce-que-datan', '<p>Un site de décryptage des votes de l''Assemblée nationale.</p>', 'published', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00'
FROM faq_categorie WHERE slug = 'datan';

INSERT INTO question_quiz (source_id, numero_quiz, legislature, scrutin_numero, titre, explication, pour1, contre1, categorie_slug, categorie_nom, inverse, etat, cree_le, modifie_le) VALUES
(1, 1, 17, 8280, 'Faut-il créer un droit à l''aide à mourir ?', 'Gabarit de question pour les tests.', 'Argument pour.', 'Argument contre.', 'societe', 'Société', 0, 'published', '2026-07-16 00:00:00', '2026-07-16 00:00:00');

INSERT INTO parrainage (source_id, civilite, nom, prenom, mandat, circonscription, departement, candidat, date_publication, annee, mp_id, date_maj)
SELECT 1, 'M.', 'CLOUET', 'Hadrien', 'Député', '1re circonscription', 'Haute-Garonne', 'MÉLENCHON Jean-Luc', '2022-03-01', 2022, d.mp_id, '2022-03-08'
FROM depute d WHERE d.slug = 'hadrien-clouet'
-- La page cite les trois candidats de tête : il en faut trois.
UNION ALL SELECT 2, 'Mme', 'VIGNON', 'Corinne', 'Députée', '3e circonscription', 'Haute-Garonne', 'MACRON Emmanuel', '2022-03-01', 2022, d.mp_id, '2022-03-08'
FROM depute d WHERE d.slug = 'corinne-vignon'
UNION ALL SELECT 3, 'M.', 'AVIRAGNET', 'Joël', 'Député', '8e circonscription', 'Haute-Garonne', 'HIDALGO Anne', '2022-03-01', 2022, d.mp_id, '2022-03-08'
FROM depute d WHERE d.slug = 'joel-aviragnet';
