<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sample lists of the showcase seed (tools/showcase/seed.php): the team,
 * the catalogue, customer names, countries and cities. Nothing here names a
 * real person or company; every e-mail address ends in example.com.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// key => first name, last name, title, department, role, city.
// Roles: 1 Designer, 2 Manager, 3 User.
function sc_data_team()
{
    return array(
        'maya'   => array('Maya', 'Chen', 'Head of Sales', 'Sales', 2, 'Toronto'),
        'daniel' => array('Daniel', 'Okafor', 'Product Designer', 'Design', 1, 'London'),
        'sofia'  => array('Sofia', 'Rossi', 'Customer Support Lead', 'Support', 2, 'Milan'),
        'lucas'  => array('Lucas', 'Meyer', 'Operations Manager', 'Operations', 2, 'Berlin'),
        'priya'  => array('Priya', 'Nair', 'Marketing Specialist', 'Marketing', 3, 'Singapore'),
    );
}

// Group => description, then products as name, price in cents, stock,
// shippable. One shelf per kind of thing a site can sell, so no trade owns
// the catalogue.
function sc_data_catalogue()
{
    return array(
        'Home & Living' => array('Things for rooms people live in', array(
            array('Oak Desk Lamp', 8900, 34, 1),
            array('Linen Throw Blanket', 6400, 52, 1),
            array('Ceramic Pour-Over Set', 4800, 41, 1),
            array('Walnut Serving Board', 3900, 67, 1),
            array('Scented Candle Trio', 3200, 88, 1),
            array('Wool Area Rug 120 x 180', 21900, 9, 1),
            array('Stoneware Dinner Set', 12900, 17, 1),
            array('Glass Storage Jars (Set of 4)', 2800, 73, 1),
        )),
        'Tech Accessories' => array('Small things beside a screen', array(
            array('Wireless Charging Pad', 3900, 120, 1),
            array('Aluminium Laptop Stand', 5900, 64, 1),
            array('Mechanical Keyboard 75%', 11900, 28, 1),
            array('USB-C Hub 7-in-1', 4900, 95, 1),
            array('Noise-Isolating Earbuds', 7900, 46, 1),
            array('Felt Desk Mat', 2900, 110, 1),
            array('Webcam Privacy Cover (3 Pack)', 900, 240, 1),
        )),
        'Apparel' => array('Everyday clothes and bags', array(
            array('Organic Cotton Tee', 2800, 150, 1),
            array('Merino Crew Sweater', 9800, 38, 1),
            array('Canvas Tote Bag', 2400, 132, 1),
            array('Waxed Cotton Backpack', 13900, 21, 1),
            array('Ribbed Beanie', 2200, 96, 1),
            array('Everyday Socks (5 Pack)', 1900, 180, 1),
        )),
        'Stationery' => array('Paper, pens and planners', array(
            array('Dot Grid Notebook A5', 1600, 210, 1),
            array('Weekly Planner 2027', 2400, 140, 1),
            array('Brass Fountain Pen', 5400, 33, 1),
            array('Letterpress Card Set', 1800, 77, 1),
            array('Desk Calendar 2027', 2100, 58, 1),
        )),
        'Digital Downloads' => array('Files delivered right after payment', array(
            array('Brand Guidelines Template', 2900, 0, 0),
            array('Icon Pack: 600 Line Icons', 1900, 0, 0),
            array('Photo Preset Collection', 2400, 0, 0),
            array('E-book: Selling Across Borders', 1500, 0, 0),
        )),
        'Services' => array('Time booked with the team', array(
            array('Strategy Call (60 Minutes)', 15000, 0, 0),
            array('Website Review', 29000, 0, 0),
            array('Onboarding Workshop', 49000, 0, 0),
            array('Design Sprint (One Week)', 240000, 0, 0),
        )),
        'Events' => array('Tickets to meet in person or online', array(
            array('Spring Meetup Ticket', 4500, 80, 0),
            array('Online Masterclass Seat', 8900, 200, 0),
            array('Annual Conference Pass', 34900, 60, 0),
        )),
        'Memberships' => array('Plans that renew', array(
            array('Studio Membership (Monthly)', 1900, 0, 0),
            array('Studio Membership (Yearly)', 19000, 0, 0),
            array('Gift Card', 5000, 0, 0),
        )),
    );
}

// Country code => weight, currency, then places as array(city, state, zip).
// The United States leads, so the sales map opens on the world.
function sc_data_countries()
{
    return array(
        'US' => array(30, 'USD', array(
            array('New York', 'NY', '10013'), array('Brooklyn', 'NY', '11201'), array('Los Angeles', 'CA', '90012'), array('San Francisco', 'CA', '94107'),
            array('San Diego', 'CA', '92101'), array('Austin', 'TX', '78701'), array('Houston', 'TX', '77002'), array('Chicago', 'IL', '60607'),
            array('Seattle', 'WA', '98101'), array('Portland', 'OR', '97205'), array('Denver', 'CO', '80202'), array('Boston', 'MA', '02110'),
            array('Miami', 'FL', '33130'), array('Atlanta', 'GA', '30303'), array('Minneapolis', 'MN', '55401'), array('Nashville', 'TN', '37203'),
            array('Philadelphia', 'PA', '19103'), array('Phoenix', 'AZ', '85004'), array('Raleigh', 'NC', '27601'), array('Columbus', 'OH', '43215'),
        )),
        'GB' => array(11, 'GBP', array(array('London', 'England', 'E1 6AN'), array('Manchester', 'England', 'M1 1AE'), array('Bristol', 'England', 'BS1 4DJ'), array('Edinburgh', 'Scotland', 'EH1 1YZ'), array('Leeds', 'England', 'LS1 4AP'))),
        'DE' => array(10, 'EUR', array(array('Berlin', 'Berlin', '10115'), array('Hamburg', 'Hamburg', '20095'), array('Munich', 'Bavaria', '80331'), array('Cologne', 'North Rhine-Westphalia', '50667'), array('Leipzig', 'Saxony', '04109'))),
        'FR' => array(7, 'EUR', array(array('Paris', 'Île-de-France', '75003'), array('Lyon', 'Auvergne-Rhône-Alpes', '69002'), array('Bordeaux', 'Nouvelle-Aquitaine', '33000'), array('Nantes', 'Pays de la Loire', '44000'))),
        'CA' => array(7, 'CAD', array(array('Toronto', 'ON', 'M5V 2T6'), array('Vancouver', 'BC', 'V6B 1A1'), array('Montreal', 'QC', 'H2Y 1C6'), array('Calgary', 'AB', 'T2P 1J9'))),
        'AU' => array(5, 'AUD', array(array('Sydney', 'NSW', '2000'), array('Melbourne', 'VIC', '3000'), array('Brisbane', 'QLD', '4000'), array('Perth', 'WA', '6000'))),
        'NL' => array(4, 'EUR', array(array('Amsterdam', 'North Holland', '1012 JS'), array('Rotterdam', 'South Holland', '3011 AA'), array('Utrecht', 'Utrecht', '3511 AX'))),
        'ES' => array(4, 'EUR', array(array('Madrid', 'Madrid', '28004'), array('Barcelona', 'Catalonia', '08002'), array('Valencia', 'Valencia', '46001'))),
        'IT' => array(4, 'EUR', array(array('Milan', 'Lombardy', '20121'), array('Rome', 'Lazio', '00184'), array('Turin', 'Piedmont', '10121'))),
        'JP' => array(3, 'JPY', array(array('Tokyo', 'Tokyo', '150-0001'), array('Osaka', 'Osaka', '530-0001'), array('Kyoto', 'Kyoto', '600-8216'))),
        'BR' => array(3, 'USD', array(array('São Paulo', 'São Paulo', '01310-100'), array('Rio de Janeiro', 'Rio de Janeiro', '20040-020'), array('Curitiba', 'Paraná', '80010-000'))),
        'TR' => array(3, 'USD', array(array('Kadıköy', 'İstanbul', '34710'), array('Konak', 'İzmir', '35250'), array('Çankaya', 'Ankara', '06690'))),
        'SE' => array(2, 'EUR', array(array('Stockholm', 'Stockholm', '111 20'), array('Gothenburg', 'Västra Götaland', '411 03'))),
        'IN' => array(2, 'USD', array(array('Bengaluru', 'Karnataka', '560001'), array('Mumbai', 'Maharashtra', '400001'), array('Pune', 'Maharashtra', '411001'))),
        'AE' => array(2, 'USD', array(array('Dubai', 'Dubai', '00000'), array('Abu Dhabi', 'Abu Dhabi', '00000'))),
        'SG' => array(2, 'USD', array(array('Singapore', 'Singapore', '048616'))),
        'MX' => array(2, 'USD', array(array('Mexico City', 'Mexico City', '06600'), array('Guadalajara', 'Jalisco', '44100'))),
        'PL' => array(2, 'EUR', array(array('Warsaw', 'Masovia', '00-001'), array('Kraków', 'Lesser Poland', '31-001'))),
    );
}

// First names that fit each country, so a row reads as one person.
function sc_data_first_names($country)
{
    $names = array(
        'US' => array('Olivia', 'Liam', 'Emma', 'Noah', 'Ava', 'Ethan', 'Mia', 'Mason', 'Harper', 'Logan', 'Zoe', 'Caleb', 'Nora', 'Owen', 'Jasmine', 'Marcus', 'Elena', 'Andre'),
        'GB' => array('Amelia', 'Oliver', 'Isla', 'George', 'Freya', 'Harry', 'Poppy', 'Arthur', 'Imogen', 'Callum'),
        'DE' => array('Hannah', 'Jonas', 'Lea', 'Felix', 'Mila', 'Paul', 'Clara', 'Moritz', 'Lena', 'Tobias'),
        'FR' => array('Camille', 'Hugo', 'Léa', 'Louis', 'Chloé', 'Jules', 'Manon', 'Théo'),
        'CA' => array('Charlotte', 'William', 'Sophie', 'Benjamin', 'Chloe', 'Nathan', 'Maya', 'Lucas'),
        'AU' => array('Matilda', 'Jack', 'Ruby', 'Cooper', 'Evie', 'Lachlan', 'Willow', 'Hamish'),
        'NL' => array('Sanne', 'Daan', 'Emma', 'Bram', 'Lotte', 'Sem'),
        'ES' => array('Lucía', 'Pablo', 'Martina', 'Álvaro', 'Carmen', 'Diego'),
        'IT' => array('Giulia', 'Matteo', 'Chiara', 'Lorenzo', 'Francesca', 'Luca'),
        'JP' => array('Yuki', 'Haruto', 'Aoi', 'Ren', 'Sakura', 'Kaito'),
        'BR' => array('Beatriz', 'Rafael', 'Larissa', 'Thiago', 'Camila', 'Bruno'),
        'TR' => array('Elif', 'Emre', 'Zeynep', 'Kerem', 'Defne', 'Can'),
        'SE' => array('Elsa', 'Oscar', 'Maja', 'Viktor'),
        'IN' => array('Ananya', 'Arjun', 'Diya', 'Rohan', 'Kavya', 'Vikram'),
        'AE' => array('Layla', 'Omar', 'Noor', 'Yusuf'),
        'SG' => array('Wei Ling', 'Jun Hao', 'Mei', 'Darren'),
        'MX' => array('Valentina', 'Santiago', 'Ximena', 'Mateo'),
        'PL' => array('Zofia', 'Jakub', 'Maja', 'Kacper'),
    );

    return isset($names[$country]) ? $names[$country] : $names['US'];
}

function sc_data_last_names($country)
{
    $names = array(
        'US' => array('Bennett', 'Carter', 'Hayes', 'Brooks', 'Sullivan', 'Reed', 'Foster', 'Nguyen', 'Ramirez', 'Coleman', 'Parker', 'Kim', 'Morgan', 'Price', 'Jenkins', 'Ortiz', 'Walsh', 'Patel'),
        'GB' => array('Hughes', 'Clarke', 'Whitfield', 'Barnes', 'Fletcher', 'Marsh', 'Ashworth', 'Doyle'),
        'DE' => array('Schneider', 'Weber', 'Hoffmann', 'Krüger', 'Lange', 'Vogel', 'Brandt', 'Keller'),
        'FR' => array('Laurent', 'Moreau', 'Girard', 'Roux', 'Fontaine', 'Lambert'),
        'CA' => array('Tremblay', 'MacDonald', 'Gagnon', 'Singh', 'Campbell', 'Leblanc'),
        'AU' => array('Kelly', 'Fraser', 'Nguyen', 'Mitchell', 'Walker', 'Ryan'),
        'NL' => array('de Vries', 'Jansen', 'Bakker', 'Visser', 'Smit'),
        'ES' => array('García', 'Navarro', 'Romero', 'Molina', 'Serrano'),
        'IT' => array('Bianchi', 'Romano', 'Ricci', 'Greco', 'Conti'),
        'JP' => array('Tanaka', 'Sato', 'Kobayashi', 'Yamamoto', 'Ito'),
        'BR' => array('Oliveira', 'Souza', 'Pereira', 'Almeida', 'Costa'),
        'TR' => array('Yıldız', 'Demir', 'Aydın', 'Kaya', 'Şahin'),
        'SE' => array('Lindqvist', 'Berg', 'Nyström', 'Holm'),
        'IN' => array('Sharma', 'Iyer', 'Mehta', 'Reddy', 'Kapoor'),
        'AE' => array('Al Mansoori', 'Haddad', 'Rahman', 'Khalil'),
        'SG' => array('Tan', 'Lim', 'Ng', 'Koh'),
        'MX' => array('Hernández', 'Morales', 'Castillo', 'Vega'),
        'PL' => array('Nowak', 'Kowalski', 'Wójcik', 'Zielińska'),
    );

    return isset($names[$country]) ? $names[$country] : $names['US'];
}

function sc_data_streets($country)
{
    $streets = array(
        'US' => array('Maple Ave', 'Cedar St', 'Lakeview Dr', 'Mission St', 'Greenwich St', 'Elm St', 'Sunset Blvd', 'Harbor Way'),
        'GB' => array('Brick Lane', 'Deansgate', 'Park Street', 'Rose Street', 'Camden Road'),
        'DE' => array('Torstraße', 'Lindenallee', 'Schillerstraße', 'Gartenweg', 'Hafenstraße'),
        'FR' => array('Rue de Bretagne', 'Rue des Carmes', 'Cours Victor Hugo', 'Rue Crébillon'),
        'CA' => array('King St W', 'Granville St', 'Rue Saint-Paul', '8 Ave SW'),
        'AU' => array('George St', 'Collins St', 'Adelaide St', 'Hay St'),
    );

    return isset($streets[$country]) ? $streets[$country] : array('Market Street', 'Station Road', 'Garden Street', 'Harbour Road', 'Central Avenue');
}

// The address of a mailbox for a name: letters without their accents.
function sc_data_email($first, $last)
{
    $plain = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $first . '.' . $last);
    $plain = preg_replace('/[^a-z.]+/', '', strtolower(str_replace(' ', '', (string) $plain)));

    return $plain . '@example.com';
}

// The pages a visit lands on and reads, as name => weight.
function sc_data_pages()
{
    return array(
        array('home', 30), array('shop', 18), array('shop/home-living', 8), array('shop/tech-accessories', 8), array('shop/apparel', 6),
        array('blog/selling-across-borders', 7), array('blog/packaging-that-arrives-whole', 4), array('blog/a-calmer-checkout', 4),
        array('pricing', 6), array('services', 5), array('events/spring-meetup', 4), array('about', 3), array('contact', 4),
        array('help/shipping-and-returns', 4), array('membership', 3),
    );
}

// Where visits come from: referrer address, host, search engine, UTM source,
// medium, campaign, weight.
function sc_data_sources()
{
    return array(
        array('https://www.google.com/', 'www.google.com', 'Google', '', '', '', 34),
        array('', '', '', '', '', '', 22),
        array('https://www.bing.com/', 'www.bing.com', 'Bing', '', '', '', 4),
        array('https://duckduckgo.com/', 'duckduckgo.com', 'DuckDuckGo', '', '', '', 3),
        array('https://www.instagram.com/', 'www.instagram.com', '', 'instagram', 'social', 'spring-launch', 9),
        array('https://www.linkedin.com/', 'www.linkedin.com', '', 'linkedin', 'social', '', 4),
        array('https://www.youtube.com/', 'www.youtube.com', '', 'youtube', 'video', '', 3),
        array('https://news.example.org/gift-guide', 'news.example.org', '', '', '', '', 4),
        array('', '', '', 'newsletter', 'email', 'december-letter', 10),
        array('https://www.google.com/', 'www.google.com', 'Google', 'google', 'cpc', 'brand-search', 7),
    );
}
