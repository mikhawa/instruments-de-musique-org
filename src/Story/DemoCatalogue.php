<?php

declare(strict_types=1);

namespace App\Story;

/**
 * Données éditoriales et commerciales de la démo (textes écrits pour le projet, HTML simple).
 * Source unique pour {@see DemoStory} et pour le script de génération des images (`fixtures/generer-images.php`).
 *
 * Tous les montants sont en centimes (int), les taux de TVA en points de base.
 */
final class DemoCatalogue
{
    /**
     * Familles : slug => [nom, publiée, présentation, instruments].
     * Instrument : [slug, nom, publié, présentation, histoire].
     *
     * @return list<array{slug: string, name: string, published: bool, presentation: string, instruments: list<array{slug: string, name: string, published: bool, presentation: string, history: string}>}>
     */
    public static function families(): array
    {
        return [
            [
                'slug' => 'cordes',
                'name' => 'Cordes',
                'published' => true,
                'presentation' => '<p>Les <strong>instruments à cordes</strong> produisent leur son par la vibration d\'une ou plusieurs cordes tendues. On distingue les cordes frottées (violon, violoncelle), pincées (guitare, harpe) et frappées (piano, classé avec les claviers).</p><p>La caisse de résonance amplifie la vibration et donne à chaque instrument son timbre.</p>',
                'instruments' => [
                    ['slug' => 'violon', 'name' => 'Violon', 'published' => true,
                        'presentation' => '<p>Le violon est un instrument à quatre cordes accordées en quintes (sol, ré, la, mi), joué avec un archet. Il mesure environ 60 centimètres.</p><p>C\'est l\'instrument le plus aigu de la famille des violons et la base de l\'orchestre à cordes.</p>',
                        'history' => '<p>Le violon apparaît en Italie du Nord au début du XVIe siècle. Les luthiers de Crémone, dont Antonio Stradivari au XVIIe siècle, en fixent la forme classique.</p><p>Il devient l\'instrument phare de la musique baroque puis de l\'orchestre symphonique.</p>'],
                    ['slug' => 'violoncelle', 'name' => 'Violoncelle', 'published' => true,
                        'presentation' => '<p>Le violoncelle est joué assis, l\'instrument posé sur le sol grâce à une pique. Ses quatre cordes sont accordées une octave sous celles de l\'alto.</p><p>Sa voix chaude évoque volontiers la voix humaine.</p>',
                        'history' => '<p>Le violoncelle naît au XVIe siècle en Italie. D\'abord cantonné à la basse continue, il devient soliste au XVIIIe siècle, notamment avec les suites de Jean-Sébastien Bach.</p>'],
                    ['slug' => 'guitare-classique', 'name' => 'Guitare classique', 'published' => true,
                        'presentation' => '<p>La guitare classique possède six cordes en nylon et un manche large. Elle se joue avec les doigts de la main droite.</p>',
                        'history' => '<p>Héritière de la vihuela et de la guitare baroque, la guitare à six cordes se fixe en Espagne au XIXe siècle grâce au luthier Antonio de Torres.</p><p>Andrés Segovia en fait un instrument de concert au XXe siècle.</p>'],
                    ['slug' => 'harpe', 'name' => 'Harpe', 'published' => true,
                        'presentation' => '<p>La harpe de concert compte quarante-sept cordes et sept pédales qui modifient la hauteur des notes.</p>',
                        'history' => '<p>Des harpes sont attestées dès l\'Antiquité en Mésopotamie et en Égypte. Le système à double mouvement, mis au point par Sébastien Érard vers 1810, donne la harpe moderne.</p>'],
                    ['slug' => 'viole-de-gambe', 'name' => 'Viole de gambe', 'published' => false,
                        'presentation' => '<p>Fiche en cours de rédaction.</p>',
                        'history' => '<p>Contenu non publié, utilisé pour tester le masquage et les erreurs 404.</p>'],
                ],
            ],
            [
                'slug' => 'vents-bois',
                'name' => 'Vents - bois',
                'published' => true,
                'presentation' => '<p>Les <strong>bois</strong> produisent un son en faisant vibrer une colonne d\'air, grâce à un biseau (flûte), une anche simple (clarinette, saxophone) ou une anche double (hautbois, basson).</p><p>Malgré leur nom, certains sont aujourd\'hui en métal, comme la flûte traversière.</p>',
                'instruments' => [
                    ['slug' => 'flute-traversiere', 'name' => 'Flûte traversière', 'published' => true,
                        'presentation' => '<p>La flûte traversière se tient sur le côté. Le son naît lorsque le souffle se brise contre l\'arête de l\'embouchure.</p>',
                        'history' => '<p>Connue en Asie depuis des millénaires, elle se répand en Europe au Moyen Âge. Theobald Böhm en perfectionne le système de clétage en 1847, toujours utilisé aujourd\'hui.</p>'],
                    ['slug' => 'clarinette', 'name' => 'Clarinette', 'published' => true,
                        'presentation' => '<p>La clarinette est un tube cylindrique muni d\'une anche simple. Elle couvre une tessiture de plus de trois octaves.</p>',
                        'history' => '<p>Inventée vers 1700 à Nuremberg par Johann Christoph Denner, elle séduit Mozart qui lui consacre un concerto en 1791. Elle est aussi centrale dans le jazz.</p>'],
                    ['slug' => 'hautbois', 'name' => 'Hautbois', 'published' => true,
                        'presentation' => '<p>Le hautbois utilise une anche double et possède un timbre nasillard et expressif. C\'est lui qui donne le la d\'accord à l\'orchestre.</p>',
                        'history' => '<p>Il dérive de la chalémie et se développe à la cour de Louis XIV au XVIIe siècle.</p>'],
                    ['slug' => 'saxophone', 'name' => 'Saxophone', 'published' => true,
                        'presentation' => '<p>Le saxophone est en laiton mais se joue avec une anche simple, ce qui le range parmi les bois.</p>',
                        'history' => '<p>Adolphe Sax, facteur belge installé à Paris, le brevète en 1846. Il connaît un immense succès dans le jazz au XXe siècle.</p>'],
                ],
            ],
            [
                'slug' => 'cuivres',
                'name' => 'Cuivres',
                'published' => true,
                'presentation' => '<p>Les <strong>cuivres</strong> sont des tubes de métal dans lesquels le musicien fait vibrer ses lèvres contre une embouchure. Pistons, coulisse ou simple longueur de tube permettent de changer de note.</p>',
                'instruments' => [
                    ['slug' => 'trompette', 'name' => 'Trompette', 'published' => true,
                        'presentation' => '<p>La trompette en si bémol possède trois pistons et un timbre brillant et puissant.</p>',
                        'history' => '<p>Des trompettes existent dès l\'Antiquité, notamment dans le tombeau de Toutânkhamon. Les pistons, inventés au début du XIXe siècle, la rendent chromatique.</p>'],
                    ['slug' => 'trombone', 'name' => 'Trombone', 'published' => true,
                        'presentation' => '<p>Le trombone à coulisse change de note en allongeant ou en raccourcissant le tube, ce qui permet des glissandi.</p>',
                        'history' => '<p>Il descend de la sacqueboute de la Renaissance. Il entre à l\'orchestre symphonique avec Beethoven.</p>'],
                    ['slug' => 'cor-d-harmonie', 'name' => 'Cor d\'harmonie', 'published' => true,
                        'presentation' => '<p>Le cor d\'harmonie est un long tube enroulé terminé par un large pavillon. Sa sonorité ronde se marie avec les bois comme avec les cuivres.</p>',
                        'history' => '<p>Issu du cor de chasse, il est doté de pistons au XIXe siècle, ce qui lui ouvre toutes les tonalités.</p>'],
                    ['slug' => 'tuba', 'name' => 'Tuba', 'published' => true,
                        'presentation' => '<p>Le tuba est le plus grave des cuivres, fondement des harmonies et des fanfares.</p>',
                        'history' => '<p>Le tuba basse est breveté en Prusse en 1835 par Wilhelm Wieprecht et Johann Moritz.</p>'],
                ],
            ],
            [
                'slug' => 'percussions',
                'name' => 'Percussions',
                'published' => true,
                'presentation' => '<p>Les <strong>percussions</strong> sonnent lorsqu\'on les frappe, les secoue ou les frotte. Certaines ont une hauteur déterminée (xylophone, timbales), d\'autres non (caisse claire, cymbales).</p>',
                'instruments' => [
                    ['slug' => 'timbales', 'name' => 'Timbales', 'published' => true,
                        'presentation' => '<p>Les timbales sont des chaudrons recouverts d\'une peau dont la tension, réglée par une pédale, fixe la hauteur.</p>',
                        'history' => '<p>Venues du Moyen-Orient avec les cavaliers, elles entrent à l\'orchestre au XVIIe siècle.</p>'],
                    ['slug' => 'xylophone', 'name' => 'Xylophone', 'published' => true,
                        'presentation' => '<p>Le xylophone est composé de lames de bois accordées, frappées avec des mailloches.</p>',
                        'history' => '<p>Présent en Afrique et en Asie du Sud-Est depuis des siècles, il est adopté par l\'orchestre européen au XIXe siècle, par exemple dans la Danse macabre de Saint-Saëns.</p>'],
                    ['slug' => 'caisse-claire', 'name' => 'Caisse claire', 'published' => true,
                        'presentation' => '<p>La caisse claire est un tambour à deux peaux dont la peau inférieure est traversée de timbres métalliques.</p>',
                        'history' => '<p>Tambour militaire à l\'origine, elle entre dans la batterie de jazz au début du XXe siècle.</p>'],
                    ['slug' => 'cajon', 'name' => 'Cajón', 'published' => true,
                        'presentation' => '<p>Le cajón est une caisse de bois sur laquelle le musicien s\'assoit pour la frapper avec les mains.</p>',
                        'history' => '<p>Il est né au Pérou chez les communautés afro-péruviennes. Paco de Lucía le fait connaître au flamenco dans les années 1970.</p>'],
                ],
            ],
            [
                'slug' => 'claviers',
                'name' => 'Claviers',
                'published' => true,
                'presentation' => '<p>Les <strong>instruments à clavier</strong> se jouent au moyen de touches. Selon les cas, elles actionnent des marteaux (piano), des plectres (clavecin) ou des tuyaux (orgue).</p>',
                'instruments' => [
                    ['slug' => 'piano', 'name' => 'Piano', 'published' => true,
                        'presentation' => '<p>Le piano compte 88 touches. Des marteaux recouverts de feutre frappent les cordes, et la force du toucher fait varier l\'intensité.</p>',
                        'history' => '<p>Bartolomeo Cristofori construit le premier pianoforte à Florence vers 1700. Au XIXe siècle, le cadre en fonte permet des cordes plus tendues et un son plus puissant.</p>'],
                    ['slug' => 'orgue', 'name' => 'Orgue', 'published' => true,
                        'presentation' => '<p>L\'orgue envoie de l\'air dans des tuyaux de longueurs variées, commandés par un ou plusieurs claviers et un pédalier.</p>',
                        'history' => '<p>L\'ancêtre de l\'orgue, l\'hydraule, est inventé à Alexandrie au IIIe siècle avant notre ère. Il s\'installe dans les églises européennes à partir du Moyen Âge.</p>'],
                    ['slug' => 'clavecin', 'name' => 'Clavecin', 'published' => true,
                        'presentation' => '<p>Dans un clavecin, chaque touche fait pincer la corde par un plectre. Le volume ne varie pas avec le toucher.</p>',
                        'history' => '<p>Répandu du XVIe au XVIIIe siècle, il est supplanté par le piano puis redécouvert au XXe siècle avec le mouvement de la musique ancienne.</p>'],
                    ['slug' => 'accordeon', 'name' => 'Accordéon', 'published' => true,
                        'presentation' => '<p>L\'accordéon fait vibrer des lames libres grâce à l\'air d\'un soufflet. La main droite joue la mélodie, la gauche les basses.</p>',
                        'history' => '<p>Il est breveté à Vienne en 1829 par Cyrill Demian. Il devient populaire dans les bals musettes français.</p>'],
                ],
            ],
            [
                'slug' => 'instruments-electroniques',
                'name' => 'Instruments électroniques',
                'published' => false,
                'presentation' => '<p>Famille non publiée, utilisée pour tester le masquage dans les menus et les erreurs 404.</p>',
                'instruments' => [
                    ['slug' => 'synthetiseur', 'name' => 'Synthétiseur', 'published' => true,
                        'presentation' => '<p>Le synthétiseur crée des sons à partir de signaux électroniques.</p>',
                        'history' => '<p>Robert Moog commercialise ses synthétiseurs modulaires dans les années 1960.</p>'],
                ],
            ],
        ];
    }

    /**
     * Produits en vente : [slug, slug de l'instrument, nom, description, prix HT en centimes, TVA en points de base, stock, publié].
     *
     * @return list<array{slug: string, instrument: string, name: string, description: string, price: int, vat: int, stock: int, published: bool}>
     */
    public static function products(): array
    {
        return [
            ['slug' => 'violon-atelier-4-4', 'instrument' => 'violon', 'name' => 'Violon d\'atelier 4/4', 'description' => '<p>Violon en épicéa et érable, monté par un luthier. Fourni avec archet et étui.</p>', 'price' => 89000, 'vat' => 2100, 'stock' => 5, 'published' => true],
            ['slug' => 'violoncelle-etude-4-4', 'instrument' => 'violoncelle', 'name' => 'Violoncelle d\'étude 4/4', 'description' => '<p>Violoncelle d\'étude en bois massif, idéal pour les premières années.</p>', 'price' => 245000, 'vat' => 2100, 'stock' => 2, 'published' => true],
            ['slug' => 'guitare-classique-cedre', 'instrument' => 'guitare-classique', 'name' => 'Guitare classique table cèdre', 'description' => '<p>Table en cèdre massif, fond et éclisses en acajou.</p>', 'price' => 52900, 'vat' => 2100, 'stock' => 8, 'published' => true],
            ['slug' => 'harpe-celtique-34-cordes', 'instrument' => 'harpe', 'name' => 'Harpe celtique 34 cordes', 'description' => '<p>Harpe celtique à leviers, 34 cordes, livrée avec housse.</p>', 'price' => 168000, 'vat' => 2100, 'stock' => 1, 'published' => true],
            ['slug' => 'flute-traversiere-argentee', 'instrument' => 'flute-traversiere', 'name' => 'Flûte traversière argentée', 'description' => '<p>Flûte en ut, corps argenté, mécanisme à plateaux fermés.</p>', 'price' => 41500, 'vat' => 2100, 'stock' => 12, 'published' => true],
            ['slug' => 'clarinette-si-bemol', 'instrument' => 'clarinette', 'name' => 'Clarinette en si bémol', 'description' => '<p>Clarinette en grenadille, 17 clés, étui rigide.</p>', 'price' => 78000, 'vat' => 2100, 'stock' => 0, 'published' => true],
            ['slug' => 'saxophone-alto-laque', 'instrument' => 'saxophone', 'name' => 'Saxophone alto verni', 'description' => '<p>Saxophone alto en mi bémol, verni or, bec et étui inclus.</p>', 'price' => 119000, 'vat' => 2100, 'stock' => 4, 'published' => true],
            ['slug' => 'trompette-si-bemol-etude', 'instrument' => 'trompette', 'name' => 'Trompette si bémol d\'étude', 'description' => '<p>Trompette en laiton verni, trois pistons.</p>', 'price' => 39000, 'vat' => 2100, 'stock' => 9, 'published' => true],
            ['slug' => 'timbale-orchestre-26', 'instrument' => 'timbales', 'name' => 'Timbale d\'orchestre 26 pouces', 'description' => '<p>Chaudron en cuivre, accord à pédale.</p>', 'price' => 215000, 'vat' => 2100, 'stock' => 1, 'published' => true],
            ['slug' => 'cajon-flamenco', 'instrument' => 'cajon', 'name' => 'Cajón flamenco', 'description' => '<p>Cajón en bouleau avec cordes de timbre réglables.</p>', 'price' => 12900, 'vat' => 2100, 'stock' => 25, 'published' => true],
            ['slug' => 'piano-numerique-88-touches', 'instrument' => 'piano', 'name' => 'Piano numérique 88 touches', 'description' => '<p>Clavier lesté à toucher pondéré, trois pédales.</p>', 'price' => 64900, 'vat' => 2100, 'stock' => 6, 'published' => true],
            ['slug' => 'accordeon-diatonique-bal', 'instrument' => 'accordeon', 'name' => 'Accordéon diatonique de bal', 'description' => '<p>Accordéon diatonique deux rangs, 8 basses.</p>', 'price' => 34900, 'vat' => 2100, 'stock' => 3, 'published' => true],
            ['slug' => 'partition-suites-violoncelle-bach', 'instrument' => 'violoncelle', 'name' => 'Partitions : suites pour violoncelle de Bach', 'description' => '<p>Édition imprimée, taux réduit de TVA applicable aux livres.</p>', 'price' => 1890, 'vat' => 600, 'stock' => 40, 'published' => true],
            ['slug' => 'dvd-initiation-orgue', 'instrument' => 'orgue', 'name' => 'Cours d\'initiation à l\'orgue (support numérique)', 'description' => '<p>Produit de démonstration avec taux de TVA nul.</p>', 'price' => 2500, 'vat' => 0, 'stock' => 100, 'published' => true],
            ['slug' => 'viole-de-gambe-ancienne', 'instrument' => 'viole-de-gambe', 'name' => 'Viole de gambe (non publiée)', 'description' => '<p>Produit non publié, absent du catalogue.</p>', 'price' => 320000, 'vat' => 2100, 'stock' => 1, 'published' => false],
        ];
    }
}
