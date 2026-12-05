<?php

namespace App\Support;

/**
 * The picture for a category that has none of its own: a line icon chosen from
 * the category's name, so a shopper can tell the categories apart at a glance.
 *
 * Every icon is drawn on the same 24 × 24 grid with the same rounded stroke, so
 * a row of them reads as one set. The rules run from the most specific name to
 * the most general — "Car Care" is a wash, not a car; "Kitchen Tools" a whisk,
 * not a wrench — and each word matches from its start, with a word ending where
 * it matters, so "car" never catches "Carpets" and "pan" never "Panjabi". A
 * name nothing matches gets the shopping bag.
 */
final class CategoryIcon
{
    /** The shopping bag: a category no rule recognises. */
    public const FALLBACK = 'bag';

    /**
     * Name patterns, most specific first; the first that matches wins.
     *
     * @var list<array{0: string, 1: string}>
     */
    private const RULES = [
        // Names that would otherwise be caught by a more general word below.
        ['baby bedding|cribs?\b|cots?\b', 'crib'],
        ['kitchen tools?|utensils?\b|whisk|spatula', 'whisk'],
        ['kitchen organi[sz]', 'shelves'],
        ['beauty tools?|makeup brush', 'brush'],
        ['vacuum', 'vacuum'],
        ['pet food', 'pet-bowl'],
        ['baby toys?|rattles?\b', 'rattle'],
        ['outdoor toys?|kites?\b', 'kite'],
        ['educational toys?|learning toys?', 'abacus'],
        ['kids? furniture', 'crib'],
        ['kids (&|and) baby|baby fashion', 'onesie'],

        // Automotive
        ['car ?care|car ?wash', 'car-wash'],
        ['car ?electronic', 'zap'],
        ['car ?seats?', 'car-seat'],
        ['helmets?|riding', 'helmet'],
        ['motor ?cycles?|motor ?bikes?', 'motorbike'],
        ['lubricants?|engine oil|oils? (&|and) lub', 'oil-can'],
        ['spare|parts?\b', 'cog'],
        ['automotive|cars?\b', 'car'],

        // Tools & home improvement
        ['power tools?|drills?\b', 'drill'],
        ['hand tools?|hammers?\b', 'hammer'],
        ['tools?\b|home improvement', 'wrench'],
        ['electrical|wiring|switch', 'plug'],
        ['plumbing|sanitary|faucets?|taps?\b', 'faucet'],
        ['hardware|screws?\b|bolts?\b', 'bolt'],
        ['home security|security|cctv|locks?\b', 'shield-lock'],
        ['lighting|lights?\b|lamps?\b|bulbs?\b', 'bulb'],
        ['diy\b|paints?\b', 'paint-roller'],
        ['bathroom|shower', 'shower'],
        ['bath\b|baths\b', 'bath'],

        // Beauty & personal care
        ['personal care appliances?|trimmers?\b|shavers?\b|hair ?dryers?', 'hair-dryer'],
        ['makeup|cosmetics?|lipsticks?', 'lipstick'],
        ['fragrances?|perfumes?|attar|deodorants?', 'perfume'],
        ['oral\b|tooth|teeth|dental', 'tooth'],
        ['hair', 'comb'],
        ['skin', 'sparkles'],
        ['body ?care|lotions?', 'lotion'],
        ['grooming', 'scissors'],
        ['feminine', 'flower'],
        ['hygiene|soaps?\b|hand ?wash|sanitizers?', 'pump'],
        ['beauty|personal care', 'sparkles'],

        // Books & stationery
        ['academic|textbooks?|education', 'graduation'],
        ['religious books?|quran|islamic books?', 'book-moon'],
        ['children\'?s books?|kids? books?', 'book-child'],
        ['notebooks?|diar(y|ies)\b', 'notebook'],
        ['writing|pens?\b|pencils?\b', 'pen'],
        ['art supplies|arts? (&|and) crafts?|crafts?\b|art\b', 'palette'],
        ['office supplies', 'paperclip'],
        ['school supplies', 'ruler'],
        ['books?\b|stationery', 'book'],

        // Electronics
        ['audio|headphones?|earphones?|speakers?|earbuds', 'headphones'],
        ['cameras?\b|photography', 'camera'],
        ['computer accessor|keyboards?|mouse|mice\b', 'mouse'],
        ['laptops?', 'laptop'],
        ['computers?\b|desktops?\b|monitors?\b', 'monitor'],
        ['gaming|consoles?\b|video games?', 'gamepad'],
        ['mobile accessor|phone accessor|chargers?\b|power ?banks?|cables?\b', 'charging'],
        ['mobile phones?|smart ?phones?|phones?\b|mobiles?\b', 'phone'],
        ['networking|routers?\b|wi-?fi', 'wifi'],
        ['smart ?watch|wearables?', 'smartwatch'],
        ['storage devices?|hard ?drives?|memory cards?|pen ?drives?|ssd\b', 'drive'],
        ['tablets?\b|ipads?\b', 'tablet'],
        ['tvs?\b|televisions?', 'tv'],
        ['electronics?\b|gadgets?', 'chip'],

        // Furniture
        ['bedroom|beds?\b', 'bed'],
        ['dining furniture|dining tables?', 'table'],
        ['office furniture|office chairs?', 'office-chair'],
        ['outdoor furniture|garden', 'umbrella'],
        ['storage furniture|cabinets?|wardrobes?|almirah', 'cabinet'],
        ['living room|sofas?\b|furniture', 'sofa'],

        // Gifts & lifestyle
        ['personali[sz]ed', 'tag-heart'],
        ['musical|instruments?\b|guitars?\b', 'music'],
        ['party|parties', 'party'],
        ['religious', 'moon-star'],
        ['travel|luggage|suitcases?', 'plane'],
        ['gifts?\b|lifestyle', 'gift'],

        // Pets
        ['birds?\b', 'bird'],
        ['cats?\b|kittens?\b', 'cat'],
        ['dogs?\b|puppy|puppies', 'dog'],
        ['fish|aquarium', 'fish'],
        ['pet toys?', 'tennis-ball'],
        ['pets?\b', 'paw'],

        // Grocery & food
        ['tea\b|coffee', 'coffee'],
        ['beverages?|drinks?\b|juices?\b', 'soda'],
        ['breakfast|cereals?', 'egg'],
        ['cooking essentials?|ready ?mix|sauces?', 'soup'],
        ['dairy|milk', 'milk'],
        ['lentils?|dal\b|pulses\b', 'lentils'],
        ['rice\b|grains?\b|flour|atta\b', 'wheat'],
        ['spices?\b|masala', 'chili'],
        ['oils?\b|ghee', 'oil-bottle'],
        ['snacks?\b|biscuits?|chips\b|cookies?', 'cookie'],
        ['grocery|groceries|food(?! storage)', 'basket'],

        // Health
        ['first aid|medical kits?|medicines?', 'first-aid'],
        ['fitness equipment|gym\b', 'kettlebell'],
        ['fitness|exercise|yoga', 'dumbbell'],
        ['health devices?|medical devices?|thermometers?|blood pressure|stethoscopes?', 'stethoscope'],
        ['mobility|wheelchairs?', 'wheelchair'],
        ['orthop(a)?edic', 'bone'],
        ['health|wellness|medical', 'heart-pulse'],

        // Home & living
        ['bedding|bed ?sheets?|pillows?|blankets?|quilts?', 'bed-double'],
        ['cleaning|cleaners?\b|detergents?|mops?\b|brooms?\b', 'broom'],
        ['curtains?|blinds\b', 'curtains'],
        ['decor|wall art|frames?\b|vases?\b', 'frame'],
        ['household', 'bucket'],
        ['rugs?\b|carpets?|mats?\b', 'rug'],
        ['storage (&|and) organi|storage box', 'archive'],
        ['home (&|and) living', 'house'],

        // Home appliances
        ['air ?conditioners?|ac\b', 'air-conditioner'],
        ['fans?\b', 'fan'],
        ['irons?\b|steamers?', 'iron'],
        ['refrigerators?|fridges?|freezers?', 'fridge'],
        ['washing machines?|laundry', 'washer'],
        ['water heaters?|geysers?', 'heater'],
        ['water purifiers?|water filters?', 'purifier'],
        ['small appliances?|kettles?', 'kettle'],

        // Kitchen & dining
        ['kitchen appliances?|blenders?|mixers?|juicers?', 'blender'],
        ['bakeware|baking', 'cake'],
        ['cookware|pots?\b|pans?\b', 'pot'],
        ['dinnerware|plates?\b|cutlery|tableware', 'utensils'],
        ['drinkware|glass(es|ware)?\b|mugs?\b|cups?\b|bottles?\b', 'glass'],
        ['food storage|containers?|lunch ?box', 'container'],
        ['kitchen|dining', 'chef-hat'],
        ['appliances?|microwaves?|ovens?\b', 'microwave'],
        ['home', 'house'],

        // Mother & baby
        ['baby feeding|feeding bottles?|feeders?', 'baby-bottle'],
        ['baby gear|strollers?|prams?\b', 'stroller'],
        ['baby safety', 'shield'],
        ['diapers?|wipes\b', 'diaper'],
        ['maternity|mother', 'heart'],
        ['baby cloth', 'onesie'],
        ['baby accessor', 'pacifier'],
        ['baby', 'baby'],

        // Shoes & accessories
        ['backpacks?|school bags?', 'backpack'],
        ['wallets?|purses?', 'wallet'],
        ['belts?\b', 'belt'],
        ['sunglasses|eyewear', 'glasses'],
        ['watch(es)?\b', 'watch'],
        ['women\'?s shoes|heels?\b|sandals?', 'heel'],
        ['shoes?\b|footwear|sneakers?|boots?\b', 'sneaker'],
        ['bags?\b|handbags?', 'handbag'],
        ['jewel|fashion accessor|ornaments?', 'gem'],
        ['kids? accessor|caps?\b|hats?\b', 'cap'],

        // Toys & games
        ['board games?|chess|ludo|card games?', 'dice'],
        ['building|blocks\b|lego', 'blocks'],
        ['dolls?\b', 'doll'],
        ['puzzles?', 'puzzle'],
        ['remote control|rc toys?|drones?', 'remote'],
        ['toy vehicles?|toy cars?', 'truck'],
        ['toys?\b|games?\b', 'teddy'],

        // Sports & outdoors
        ['badminton|shuttle', 'shuttlecock'],
        ['cricket', 'cricket'],
        ['cycling|cycles?\b|bicycles?', 'bicycle'],
        ['football|soccer', 'football'],
        ['camping|hiking|tents?\b', 'tent'],
        ['swimming|swim\b', 'waves'],
        ['sports accessor', 'stopwatch'],
        ['sportswear|activewear|jerseys?', 'jersey'],
        ['sports?\b|outdoors?\b', 'trophy'],

        // Clothing
        ['abaya|burqa|borka', 'abaya'],
        ['hijabs?|scarf|scarves|orna\b', 'hijab'],
        ['sarees?|saris?\b', 'saree'],
        ['three[- ]piece', 'three-piece'],
        ['salwar|kameez', 'salwar'],
        ['panjabi|punjabi|kurta|kurti|fatua', 'kurta'],
        ['dresses|dress\b|gowns?\b|frocks?', 'dress'],
        ['nightwear|sleepwear|pajamas?|nighty', 'moon'],
        ['innerwear|underwear|lingerie', 'singlet'],
        ['jackets?|hoodies?|sweaters?|winter ?wear|coats?\b', 'jacket'],
        ['shorts\b', 'shorts'],
        ['jeans|trousers?|pants\b', 'trousers'],
        ['t-?shirts?|tees?\b', 'tshirt'],
        ['polo|shirts?\b', 'shirt'],
        ['tops?\b|blouses?', 'blouse'],
        ['school ?wear|uniforms?', 'tie'],
        ['girls?\b', 'dress'],
        ['boys?\b', 'tshirt'],
        ['women|ladies', 'dress'],
        ['kids?\b|children', 'onesie'],
        ['men\b|mens\b|fashion|cloth', 'tshirt'],
    ];

    /**
     * The line art of each icon: the inside of a 24 × 24 SVG.
     *
     * @var array<string, string>
     */
    private const ICONS = [
        'bag' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',

        // Automotive
        'car' => '<path d="M19 17h2a1 1 0 0 0 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4a1 1 0 0 0 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/>',
        'car-wash' => '<path d="M7 16.3c2.2 0 4-1.83 4-4.05 0-1.16-.57-2.26-1.71-3.19S7.29 6.75 7 5.3c-.29 1.45-1.14 2.84-2.29 3.76S3 11.1 3 12.25c0 2.22 1.8 4.05 4 4.05z"/><path d="M12.56 6.6A10.97 10.97 0 0 0 14 3.02c.5 2.5 2 4.9 4 6.5s3 3.5 3 5.5a6.98 6.98 0 0 1-11.91 4.97"/>',
        'zap' => '<path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/>',
        'car-seat' => '<path d="M7 3h3a2 2 0 0 1 2 2v7h5a3 3 0 0 1 3 3v2H9a2 2 0 0 1-2-2z"/><path d="M4 21h17"/><path d="M10 17v4"/><path d="M18 17v4"/>',
        'helmet' => '<path d="M4 16a8 8 0 1 1 16 0v1a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M12 8v5h8"/><path d="M4 15h4"/>',
        'motorbike' => '<circle cx="5" cy="17" r="3"/><circle cx="19" cy="17" r="3"/><path d="M8 17h4l3-5h-5l-2 2"/><path d="M15 12l-1-4h3l2 9"/><path d="M6 11h4"/>',
        'oil-can' => '<path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/><path d="M9.5 15.5a2.5 2.5 0 0 0 2.5 2.5"/>',
        'cog' => '<path d="M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Z"/><path d="M12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/><path d="M12 2v2"/><path d="M12 22v-2"/><path d="m17 20.66-1-1.73"/><path d="M11 10.27 7 3.34"/><path d="m20.66 17-1.73-1"/><path d="m3.34 7 1.73 1"/><path d="M14 12h8"/><path d="M2 12h2"/><path d="m20.66 7-1.73 1"/><path d="m3.34 17 1.73-1"/><path d="m17 3.34-1 1.73"/><path d="m11 13.73-4 6.93"/>',

        // Tools & home improvement
        'wrench' => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'hammer' => '<path d="m15 12-8.37 8.37a1 1 0 1 1-3-3L12 9"/><path d="m18 15 4-4"/><path d="m21.5 11.5-1.91-1.91A2 2 0 0 1 19 8.17V7l-2.26-2.26a6 6 0 0 0-4.2-1.76L9 2.96l.92.82A6.18 6.18 0 0 1 12 8.4V10l2 2h1.17a2 2 0 0 1 1.42.59L18.5 14.5"/>',
        'drill' => '<path d="M3 5h10a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2H3z"/><path d="M15 7h3l3 1-3 1h-3"/><path d="M6 11l1.5 9a1 1 0 0 0 1 1h2a1 1 0 0 0 1-1L10 11"/>',
        'plug' => '<path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z"/>',
        'faucet' => '<path d="M4 9h9a4 4 0 0 1 4 4v2h-3v-2a1 1 0 0 0-1-1H4z"/><path d="M8 9V5"/><path d="M5 5h6"/><path d="M15.5 18.5v.01"/><path d="M15.5 21.5v.01"/>',
        'bolt' => '<path d="M12 2 20.66 7v10L12 22l-8.66-5V7z"/><circle cx="12" cy="12" r="3.5"/>',
        'shield-lock' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><rect x="9" y="11" width="6" height="5" rx="1"/><path d="M10 11V9.5a2 2 0 0 1 4 0V11"/>',
        'bulb' => '<path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/>',
        'paint-roller' => '<rect width="16" height="6" x="2" y="2" rx="2"/><path d="M10 16v-2a2 2 0 0 1 2-2h8a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect width="4" height="6" x="8" y="16" rx="1"/>',
        'shower' => '<path d="m4 4 2.5 2.5"/><path d="M13.5 6.5a4.95 4.95 0 0 0-7 7"/><path d="M15 5 5 15"/><path d="M14 17v.01"/><path d="M10 16v.01"/><path d="M13 13v.01"/><path d="M16 10v.01"/><path d="M11 20v.01"/><path d="M17 14v.01"/><path d="M20 11v.01"/>',
        'bath' => '<path d="M10 4 8 6"/><path d="M17 19v2"/><path d="M2 12h20"/><path d="M7 19v2"/><path d="M9 5 7.62 3.62A2.12 2.12 0 0 0 4 5v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/>',

        // Beauty & personal care
        'sparkles' => '<path d="M9.94 15.5A2 2 0 0 0 8.5 14.06l-6.14-1.58a.5.5 0 0 1 0-.96L8.5 9.94A2 2 0 0 0 9.94 8.5l1.58-6.14a.5.5 0 0 1 .96 0l1.58 6.14a2 2 0 0 0 1.44 1.44l6.14 1.58a.5.5 0 0 1 0 .96l-6.14 1.58a2 2 0 0 0-1.44 1.44l-1.58 6.14a.5.5 0 0 1-.96 0z"/><path d="M20 3v4"/><path d="M22 5h-4"/>',
        'lipstick' => '<rect x="8" y="13" width="8" height="9" rx="1"/><path d="M9 13V8l3-5 3 3v7"/><path d="M8 17h8"/>',
        'perfume' => '<rect x="5" y="9" width="14" height="13" rx="3"/><path d="M9 9V6h6v3"/><path d="M10 6V3h4v3"/><circle cx="12" cy="15.5" r="2.5"/>',
        'tooth' => '<path d="M12 5.5C10.5 4 9 3.5 7.5 3.5 5 3.5 3.5 5.5 3.5 8c0 2 .8 3.5 1.5 5 .9 2 .9 4.5 1.6 6.6.3.9 1.6 1 2 .1L10 15.5c.4-1 1.6-1 2 0l1.4 4.2c.4.9 1.7.8 2-.1.7-2.1.7-4.6 1.6-6.6.7-1.5 1.5-3 1.5-5 0-2.5-1.5-4.5-4-4.5-1.5 0-3 .5-4.5 2z"/>',
        'comb' => '<path d="M3 7h18a1 1 0 0 1 1 1v3H2V8a1 1 0 0 1 1-1z"/><path d="M4 11v7"/><path d="M8 11v7"/><path d="M12 11v7"/><path d="M16 11v7"/><path d="M20 11v5"/>',
        'lotion' => '<path d="M9 2h6v4H9z"/><path d="M7 10a4 4 0 0 1 4-4h2a4 4 0 0 1 4 4v10a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2z"/><path d="M7 13h10"/>',
        'scissors' => '<circle cx="6" cy="6" r="3"/><path d="M8.12 8.12 12 12"/><path d="M20 4 8.12 15.88"/><circle cx="6" cy="18" r="3"/><path d="M14.8 14.8 20 20"/>',
        'brush' => '<path d="m14.62 14.62 6.71-6.71a2.12 2.12 0 0 0-3-3l-6.71 6.71"/><path d="M8 13.5c-1.5 0-3 1.2-3 3 0 1.4-1 2.5-3 2.5 1.5 2 3.5 3 6 3 2.5 0 4.5-2 4.5-4.5 0-2.2-1.8-4-4.5-4z"/>',
        'hair-dryer' => '<circle cx="8.5" cy="8.5" r="5.5"/><circle cx="8.5" cy="8.5" r="2"/><path d="M14 6.5h6.5l-1 4H14"/><path d="M8 14l1.5 8h3L11 14"/>',
        'flower' => '<circle cx="12" cy="12" r="3"/><path d="M12 16.5A4.5 4.5 0 1 1 7.5 12 4.5 4.5 0 1 1 12 7.5a4.5 4.5 0 1 1 4.5 4.5 4.5 4.5 0 1 1-4.5 4.5"/><path d="M12 7.5V9"/><path d="M7.5 12H9"/><path d="M16.5 12H15"/><path d="M12 16.5V15"/><path d="m8 8 1.88 1.88"/><path d="M14.12 9.88 16 8"/><path d="m8 16 1.88-1.88"/><path d="M14.12 14.12 16 16"/>',
        'pump' => '<path d="M9 2h4v3"/><path d="M13 3h3"/><path d="M10 5h4v3h-4z"/><rect x="6" y="8" width="12" height="14" rx="3"/><path d="M9.5 14h5"/>',

        // Books & stationery
        'book' => '<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>',
        'graduation' => '<path d="M21.42 10.92a1 1 0 0 0-.02-1.84L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.83l8.57 3.91a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>',
        'book-moon' => '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/><path d="M15.5 6.5a3 3 0 1 0 0 6 3.5 3.5 0 1 1 0-6z"/>',
        'book-child' => '<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/><path d="m13 6 .9 1.8 2 .3-1.45 1.4.35 2-1.8-.95-1.8.95.35-2L10.1 8.1l2-.3z"/>',
        'notebook' => '<path d="M2 6h4"/><path d="M2 10h4"/><path d="M2 14h4"/><path d="M2 18h4"/><rect width="16" height="20" x="4" y="2" rx="2"/><path d="M16 2v20"/>',
        'pen' => '<path d="M12 20h9"/><path d="M16.38 3.62a1 1 0 0 1 3 3L7.37 18.64a2 2 0 0 1-.86.5l-2.87.84a.5.5 0 0 1-.62-.62l.84-2.87a2 2 0 0 1 .5-.85z"/>',
        'palette' => '<circle cx="13.5" cy="6.5" r="1" fill="currentColor"/><circle cx="17.5" cy="10.5" r="1" fill="currentColor"/><circle cx="8.5" cy="7.5" r="1" fill="currentColor"/><circle cx="6.5" cy="12.5" r="1" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.93 0 1.65-.75 1.65-1.69 0-.44-.18-.84-.44-1.13-.29-.29-.44-.65-.44-1.13a1.64 1.64 0 0 1 1.67-1.67h2c3.05 0 5.55-2.5 5.55-5.55C21.97 6.01 17.46 2 12 2z"/>',
        'paperclip' => '<path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'ruler' => '<path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/>',

        // Electronics
        'headphones' => '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1v-7h3zM3 19a2 2 0 0 0 2 2h1v-7H3z"/>',
        'camera' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/>',
        'mouse' => '<rect x="5" y="2" width="14" height="20" rx="7"/><path d="M12 6v4"/>',
        'laptop' => '<path d="M20 16V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v9m16 0H4m16 0 1.28 2.55a1 1 0 0 1-.9 1.45H3.62a1 1 0 0 1-.9-1.45L4 16"/>',
        'monitor' => '<rect width="20" height="14" x="2" y="3" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/>',
        'gamepad' => '<path d="M6 11h4"/><path d="M8 9v4"/><path d="M15 12h.01"/><path d="M18 10h.01"/><path d="M17.32 5H6.68a4 4 0 0 0-3.98 3.59c-.01.05-.01.1-.02.15C2.6 9.42 2 14.46 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.41-1.41A2 2 0 0 1 9.83 16h4.34a2 2 0 0 1 1.41.59L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.55-.6-6.58-.69-7.26 0-.05-.01-.1-.02-.15A4 4 0 0 0 17.32 5z"/>',
        'charging' => '<path d="M15 7h1a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2h-2"/><path d="M6 7H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h1"/><path d="m11 7-3 5h4l-3 5"/><path d="M22 11v2"/>',
        'phone' => '<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M12 18h.01"/>',
        'wifi' => '<path d="M12 20h.01"/><path d="M2 8.82a15 15 0 0 1 20 0"/><path d="M5 12.86a10 10 0 0 1 14 0"/><path d="M8.5 16.43a5 5 0 0 1 7 0"/>',
        'smartwatch' => '<rect x="5" y="6" width="14" height="12" rx="3"/><path d="M9 6V3h6v3"/><path d="M9 18v3h6v-3"/><path d="M8.5 12h1.5l1-2 2 4 1-2h1.5"/>',
        'drive' => '<path d="M22 12H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><path d="M6 16h.01"/><path d="M10 16h.01"/>',
        'tablet' => '<rect width="18" height="20" x="3" y="2" rx="2"/><path d="M12 18h.01"/>',
        'tv' => '<rect width="20" height="15" x="2" y="7" rx="2"/><path d="m17 2-5 5-5-5"/>',
        'chip' => '<rect x="5" y="5" width="14" height="14" rx="2"/><rect x="9" y="9" width="6" height="6" rx="1"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/>',

        // Furniture
        'sofa' => '<path d="M20 9V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v3"/><path d="M2 16a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5a2 2 0 0 0-4 0v1.5a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5V11a2 2 0 0 0-4 0z"/><path d="M4 18v2"/><path d="M20 18v2"/>',
        'bed' => '<path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/>',
        'bed-double' => '<path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8"/><path d="M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4"/><path d="M12 4v6"/><path d="M2 18h20"/>',
        'table' => '<path d="M2 8h20"/><path d="M5 8v12"/><path d="M19 8v12"/><path d="M5 13h14"/><path d="M8 8V5h8v3"/>',
        'office-chair' => '<rect x="7" y="2" width="10" height="10" rx="2"/><path d="M5 12h14"/><path d="M12 12v6"/><path d="m8 22 4-4 4 4"/>',
        'umbrella' => '<path d="M22 12a10.06 10.06 1 0 0-20 0Z"/><path d="M12 12v8a2 2 0 0 0 4 0"/><path d="M12 2v1"/>',
        'cabinet' => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M4 9h16M4 15h16"/><path d="M11 5.5h2M11 12h2M11 18.5h2"/>',
        'crib' => '<path d="M3 4v17M21 4v17"/><path d="M3 8h18M3 17h18"/><path d="M7.5 8v9M12 8v9M16.5 8v9"/>',

        // Gifts & lifestyle
        'gift' => '<path d="M20 12v10H4V12"/><rect x="2" y="7" width="20" height="5"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
        'tag-heart' => '<path d="M12.59 2.59A2 2 0 0 0 11.17 2H4a2 2 0 0 0-2 2v7.17a2 2 0 0 0 .59 1.42l8.7 8.7a2.43 2.43 0 0 0 3.42 0l6.58-6.58a2.43 2.43 0 0 0 0-3.42z"/><path d="M13 9.5c.9-1 2.6-.6 2.6.9 0 1.3-2.6 3.1-2.6 3.1s-2.6-1.8-2.6-3.1c0-1.5 1.7-1.9 2.6-.9z"/>',
        'music' => '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
        'party' => '<path d="M5.8 11.3 2 22l10.7-3.79"/><path d="M4 3h.01"/><path d="M22 8h.01"/><path d="M15 2h.01"/><path d="M22 20h.01"/><path d="m22 2-2.24.75a2.9 2.9 0 0 0-1.96 3.12c.1.86-.57 1.63-1.45 1.63h-.38c-.86 0-1.6.6-1.76 1.44L14 10"/><path d="M11 13c1.93 1.93 2.83 4.17 2 5-.83.83-3.07-.07-5-2-1.93-1.93-2.83-4.17-2-5 .83-.83 3.07.07 5 2Z"/>',
        'moon-star' => '<path d="M20 15.5A8.5 8.5 0 1 1 10.5 4a7 7 0 0 0 9.5 11.5z"/><path d="m17.5 3 .7 1.5 1.6.2-1.2 1.1.3 1.7-1.4-.8-1.4.8.3-1.7-1.2-1.1 1.6-.2z"/>',
        'plane' => '<path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/>',

        // Grocery & food
        'coffee' => '<path d="M10 2v2"/><path d="M14 2v2"/><path d="M6 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/>',
        'soda' => '<path d="m6 8 1.75 12.28a2 2 0 0 0 2 1.72h4.54a2 2 0 0 0 2-1.72L18 8"/><path d="M5 8h14"/><path d="M7 15a6.47 6.47 0 0 1 5 0 6.47 6.47 0 0 0 5 0"/><path d="m12 8 1-6h2"/>',
        'egg' => '<circle cx="11.5" cy="12.5" r="3.5"/><path d="M3 8c0-3.5 2.5-6 6.5-6 5 0 4.83 3 7.5 5s5 2 5 6c0 4.5-2.5 6.5-7 6.5-2.5 0-2.5 2.5-6 2.5s-7-2-7-5.5c0-3 1.5-3 1.5-5C3.5 10 3 9 3 8Z"/>',
        'soup' => '<path d="M12 21a9 9 0 0 0 9-9H3a9 9 0 0 0 9 9Z"/><path d="M7 21h10"/><path d="M19.5 12 22 6"/><path d="M16.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.73 1.62"/><path d="M11.25 3c.27.1.8.53.74 1.36-.05.83-.93 1.2-.98 2.02-.06.78.33 1.24.72 1.62"/><path d="M6.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.74 1.62"/>',
        'milk' => '<path d="M8 2h8"/><path d="M9 2v2.79a4 4 0 0 1-.67 2.22l-.66.98A4 4 0 0 0 7 10.21V20a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-9.79a4 4 0 0 0-.67-2.22l-.66-.98A4 4 0 0 1 15 4.79V2"/><path d="M7 15a6.47 6.47 0 0 1 5 0 6.47 6.47 0 0 0 5 0"/>',
        'lentils' => '<path d="M2 12h20a10 10 0 0 1-20 0z"/><circle cx="8" cy="9" r="1"/><circle cx="12" cy="8" r="1"/><circle cx="16" cy="9" r="1"/><circle cx="10" cy="5" r="1"/><circle cx="14" cy="5" r="1"/>',
        'wheat' => '<path d="M2 22 16 8"/><path d="M3.47 12.53 5 11l1.53 1.53a3.5 3.5 0 0 1 0 4.94L5 19l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M7.47 8.53 9 7l1.53 1.53a3.5 3.5 0 0 1 0 4.94L9 15l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M11.47 4.53 13 3l1.53 1.53a3.5 3.5 0 0 1 0 4.94L13 11l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M20 2h2v2a4 4 0 0 1-4 4h-2V6a4 4 0 0 1 4-4Z"/><path d="M11.47 17.47 13 19l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L5 19l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/><path d="M15.47 13.47 17 15l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L9 15l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/><path d="M19.47 9.47 21 11l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L13 11l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/>',
        'chili' => '<path d="M17 3c-1 0-2 .8-2 2"/><path d="M15 5c-3 0-4 2-5 5s-3 6-7 7c1 2 5 3 8 1 4-2.5 6-6.5 6-10 0-2-1-3-2-3z"/>',
        'oil-bottle' => '<path d="M10 2h4v4h-4z"/><path d="M10 6c-3 1.5-4 3.5-4 6v8a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-8c0-2.5-1-4.5-4-6"/><path d="M12 12.5c-1 1.2-1.5 2-1.5 2.8a1.5 1.5 0 0 0 3 0c0-.8-.5-1.6-1.5-2.8z"/>',
        'cookie' => '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/>',
        'basket' => '<path d="m15 11-1 9"/><path d="m19 11-4-7"/><path d="M2 11h20"/><path d="m3.5 11 1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4"/><path d="M4.5 15.5h15"/><path d="m5 11 4-7"/><path d="m9 11 1 9"/>',

        // Health
        'heart-pulse' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l.5-1 2 4.5 2-7 1.5 3.5h5.27"/>',
        'stethoscope' => '<path d="M11 2v2"/><path d="M5 2v2"/><path d="M5 3H4a2 2 0 0 0-2 2v4a6 6 0 0 0 12 0V5a2 2 0 0 0-2-2h-1"/><path d="M8 15a6 6 0 0 0 12 0v-3"/><circle cx="20" cy="10" r="2"/>',
        'first-aid' => '<path d="M12 11v4"/><path d="M14 13h-4"/><path d="M16 6V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/><path d="M18 6v14"/><path d="M6 6v14"/><rect width="20" height="14" x="2" y="6" rx="2"/>',
        'dumbbell' => '<rect x="4" y="7" width="3.5" height="10" rx="1"/><rect x="16.5" y="7" width="3.5" height="10" rx="1"/><path d="M7.5 12h9"/><path d="M2 10v4"/><path d="M22 10v4"/>',
        'kettlebell' => '<path d="M8.5 9.5V7a3.5 3.5 0 0 1 7 0v2.5"/><circle cx="12" cy="15" r="6.5"/>',
        'wheelchair' => '<circle cx="16" cy="4" r="1"/><path d="m18 19 1-7-6 1"/><path d="m5 8 3-3 5.5 3-2.36 3.5"/><path d="M4.24 14.5a5 5 0 0 0 6.88 6"/><path d="M13.76 17.5a5 5 0 0 0-6.88-6"/>',
        'bone' => '<path d="M17 10c.7-.7 1.69 0 2.5 0a2.5 2.5 0 1 0 0-5 .5.5 0 0 1-.5-.5 2.5 2.5 0 1 0-5 0c0 .81.7 1.8 0 2.5l-7 7c-.7.7-1.69 0-2.5 0a2.5 2.5 0 0 0 0 5c.28 0 .5.22.5.5a2.5 2.5 0 1 0 5 0c0-.81-.7-1.8 0-2.5Z"/>',

        // Home & living
        'house' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/>',
        'broom' => '<path d="m16 22-1-4"/><path d="M19 14a1 1 0 0 0 1-1v-1a2 2 0 0 0-2-2h-3a1 1 0 0 1-1-1V4a2 2 0 0 0-4 0v5a1 1 0 0 1-1 1H6a2 2 0 0 0-2 2v1a1 1 0 0 0 1 1"/><path d="M5 14h14l1.97 6.77A1 1 0 0 1 20 22H4a1 1 0 0 1-.97-1.23z"/><path d="m8 22 1-4"/>',
        'curtains' => '<path d="M3 3h18"/><path d="M5 3v18c3-3 4-8 4-18"/><path d="M19 3v18c-3-3-4-8-4-18"/>',
        'frame' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.09-3.09a2 2 0 0 0-2.82 0L6 21"/>',
        'bucket' => '<path d="M4 8h16l-1.5 12a2 2 0 0 1-2 2h-9a2 2 0 0 1-2-2z"/><path d="M6 8a6 6 0 0 1 12 0"/><path d="M5 13h14"/>',
        'rug' => '<rect x="4" y="5" width="16" height="14" rx="1"/><rect x="8" y="9" width="8" height="6" rx="1"/><path d="M4 8H2M4 12H2M4 16H2M20 8h2M20 12h2M20 16h2"/>',
        'archive' => '<rect width="20" height="5" x="2" y="3" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8"/><path d="M10 12h4"/>',

        // Home appliances
        'microwave' => '<rect x="2" y="4" width="20" height="15" rx="2"/><rect x="5" y="7" width="10" height="9" rx="1"/><path d="M18 8v.01M18 11v.01M18 14v.01"/><path d="M6 19v2M18 19v2"/>',
        'air-conditioner' => '<rect x="2" y="4" width="20" height="9" rx="2"/><path d="M6 10h12"/><path d="M8 17c0 1-1 2-1 3"/><path d="M12 17v4"/><path d="M16 17c0 1 1 2 1 3"/>',
        'fan' => '<path d="M10.83 16.38a6.08 6.08 0 0 1-8.62-7l5.41 1.45a6.08 6.08 0 0 1 7-8.62l-1.45 5.41a6.08 6.08 0 0 1 8.62 7l-5.41-1.45a6.08 6.08 0 0 1-7 8.62l1.45-5.41Z"/><path d="M12 12v.01"/>',
        'iron' => '<path d="M3 18h18a1 1 0 0 0 1-1 8 8 0 0 0-8-8H9a6 6 0 0 0-6 6z"/><path d="M8 9V6h8"/><path d="M7 14h.01M11 14h.01M15 14h.01"/>',
        'fridge' => '<path d="M5 6a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2Z"/><path d="M5 10h14"/><path d="M15 7v6"/>',
        'vacuum' => '<path d="M10 2h4"/><path d="M12 2v8"/><rect x="8" y="10" width="8" height="8" rx="2"/><path d="M5 22h14l-1.5-4h-11z"/>',
        'washer' => '<path d="M3 6h3"/><path d="M17 6h.01"/><rect width="18" height="20" x="3" y="2" rx="2"/><circle cx="12" cy="13" r="5"/><path d="M12 18a2.5 2.5 0 0 0 0-5 2.5 2.5 0 0 1 0-5"/>',
        'heater' => '<rect x="6" y="2" width="12" height="16" rx="6"/><path d="M10 22v-4M14 22v-4"/><path d="M12 7c-1 1.2-1.5 2-1.5 3a1.5 1.5 0 0 0 3 0c0-1-.5-1.8-1.5-3z"/>',
        'purifier' => '<path d="M12 2.7c2.6 3 5 5.7 5 8.8a5 5 0 0 1-10 0c0-3.1 2.4-5.8 5-8.8z"/><path d="M9.5 12.5a2.5 2.5 0 0 0 2.5 2.5"/><path d="M5 21h14"/>',
        'kettle' => '<path d="M5 20h12"/><path d="M6 20 7.5 9h7L16 20"/><path d="M9 9V7.5a2 2 0 0 1 4 0V9"/><path d="M15.2 12H17a2.5 2.5 0 0 1 0 5h-.6"/><path d="M7.2 11.5 4 9.5"/>',

        // Kitchen & dining
        'chef-hat' => '<path d="M17 21a1 1 0 0 0 1-1v-5.35c0-.46.32-.84.73-1.04a4 4 0 0 0-2.13-7.59 5 5 0 0 0-9.19 0 4 4 0 0 0-2.13 7.59c.41.2.73.58.73 1.04V20a1 1 0 0 0 1 1Z"/><path d="M6 17h12"/>',
        'pot' => '<path d="M2 12h20"/><path d="M20 12v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="m4 8 16-4"/><path d="m8.86 6.78-.45-1.81a2 2 0 0 1 1.45-2.43l1.94-.48a2 2 0 0 1 2.43 1.46l.45 1.8"/>',
        'blender' => '<path d="M7 3h10l-1.5 11h-7z"/><path d="M8.5 14h7l1 7h-9z"/><path d="M12 17.5h.01"/><path d="M10 7h4"/>',
        'whisk' => '<path d="M12 22v-8"/><path d="M12 14c-3 0-5-3-5-6.5a5 5 0 0 1 10 0c0 3.5-2 6.5-5 6.5z"/><path d="M12 14V2"/><path d="M9.6 3.2 12 14l2.4-10.8"/>',
        'shelves' => '<path d="M3 3v18M21 3v18"/><path d="M3 9h18M3 15h18M3 21h18"/><path d="M7 9V6h3v3M14 15v-3h3v3"/>',
        'cake' => '<path d="M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8"/><path d="M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1"/><path d="M2 21h20"/><path d="M7 8v3"/><path d="M12 8v3"/><path d="M17 8v3"/><path d="M7 4h.01"/><path d="M12 4h.01"/><path d="M17 4h.01"/>',
        'utensils' => '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
        'glass' => '<path d="M5 3h14l-1.6 17.2a2 2 0 0 1-2 1.8H8.6a2 2 0 0 1-2-1.8z"/><path d="M5.6 9h12.8"/>',
        'container' => '<rect x="3" y="9" width="18" height="11" rx="2"/><path d="M2 6h20v3H2z"/><path d="M9 14h6"/>',

        // Mother & baby
        'baby' => '<circle cx="12" cy="12" r="9"/><path d="M9 11h.01"/><path d="M15 11h.01"/><path d="M9.5 15a3.5 3.5 0 0 0 5 0"/><path d="M12 3c-1.5 1-1.5 3 0 3.5"/>',
        'baby-bottle' => '<path d="M10 2h4l1 4H9z"/><path d="M8 6h8v14a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2z"/><path d="M8 11h3M8 15h3"/>',
        'stroller' => '<path d="M12 3a8 8 0 0 1 8 8h-8z"/><path d="M4 11h16l-2 5H7z"/><circle cx="8" cy="20" r="2"/><circle cx="17" cy="20" r="2"/><path d="M2 7h2l1 4"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'diaper' => '<path d="M3 6h18l-1 4a10 10 0 0 1-8 9 10 10 0 0 1-8-9z"/><path d="M8 6v3"/><path d="M16 6v3"/>',
        'heart' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'rattle' => '<circle cx="9" cy="9" r="6"/><path d="m13.5 13.5 6.5 6.5"/><circle cx="20.5" cy="20.5" r="1.5"/><path d="M7 9h4M9 7v4"/>',
        'onesie' => '<path d="M9 3a3 3 0 0 0 6 0l5 3-2 4-2-1v6l-2 6h-4l-2-6V9l-2 1-2-4z"/>',
        'pacifier' => '<circle cx="12" cy="9" r="4"/><path d="M5 14h14"/><path d="M8 14a4 4 0 0 0 8 0"/><circle cx="12" cy="20" r="2"/>',

        // Pets
        'paw' => '<circle cx="11" cy="4" r="2"/><circle cx="18" cy="8" r="2"/><circle cx="20" cy="16" r="2"/><path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.05Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>',
        'bird' => '<path d="M16 7h.01"/><path d="M3.4 18H12a8 8 0 0 0 8-8V7a4 4 0 0 0-7.28-2.3L2 20"/><path d="m20 7 2 .5-2 .5"/><path d="M10 18v3"/><path d="M14 17.75V21"/><path d="M7 18a6 6 0 0 0 3.84-10.61"/>',
        'cat' => '<path d="M12 5c.67 0 1.35.09 2 .26 1.78-2 5.03-2.84 6.42-2.26 1.4.58-.42 7-.42 7 .57 1.07 1 2.24 1 3.44C21 17.9 16.97 21 12 21s-9-3-9-7.56c0-1.25.5-2.4 1-3.44 0 0-1.89-6.42-.5-7 1.39-.58 4.72.23 6.5 2.23A9.04 9.04 0 0 1 12 5Z"/><path d="M8 14v.5"/><path d="M16 14v.5"/><path d="M11.25 16.25h1.5L12 17l-.75-.75Z"/>',
        'dog' => '<path d="M11.25 16.25h1.5L12 17z"/><path d="M16 14v.5"/><path d="M4.42 11.25A13.15 13.15 0 0 0 4 14.56C4 18.73 7.58 21 12 21s8-2.27 8-6.44a11.7 11.7 0 0 0-.49-3.31"/><path d="M8 14v.5"/><path d="M8.5 8.5c-.38 1.05-1.08 2.03-2.34 2.5-1.93.72-3.58-.3-3.66-1-.11-.99 1.18-6.53 4-7 1.92-.32 3.65.85 3.65 2.24A7.5 7.5 0 0 1 14 5.28c0-1.39 1.84-2.6 3.77-2.28 2.82.47 4.11 6.01 4 7-.08.7-1.73 1.72-3.66 1-1.26-.47-1.86-1.45-2.24-2.5"/>',
        'fish' => '<path d="M6.5 12c.94-3.46 4.94-6 8.5-6 3.56 0 6.06 2.54 7 6-.94 3.47-3.44 6-7 6s-7.56-2.53-8.5-6Z"/><path d="M18 12v.5"/><path d="M16 17.93a9.77 9.77 0 0 1 0-11.86"/><path d="M7 10.67C7 8 5.58 5.97 2.73 5.5c-1 1.5-1 5 .23 6.5-1.24 1.5-1.24 5-.23 6.5C5.58 18.03 7 16 7 13.33"/>',
        'pet-bowl' => '<path d="M2 13h20l-2 6a2 2 0 0 1-1.9 1.4H5.9A2 2 0 0 1 4 19z"/><path d="M9 8.5a1.5 1.5 0 1 1 1.5-2.5h3a1.5 1.5 0 1 1 1.5 2.5 1.5 1.5 0 1 1-1.5 2.5h-3A1.5 1.5 0 1 1 9 8.5z"/>',
        'tennis-ball' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6c3.5 3.5 3.5 9.3 0 12.8"/><path d="M18.4 5.6c-3.5 3.5-3.5 9.3 0 12.8"/>',

        // Shoes & accessories
        'backpack' => '<path d="M4 10a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M8 10h8"/><path d="M8 18h8"/><path d="M8 22v-6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/>',
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'belt' => '<rect x="2" y="9" width="20" height="6" rx="1"/><rect x="8" y="7" width="6" height="10" rx="1"/><path d="M11 12h3"/>',
        'glasses' => '<circle cx="6" cy="15" r="4"/><circle cx="18" cy="15" r="4"/><path d="M14 15a2 2 0 0 0-2-1 2 2 0 0 0-2 1"/><path d="M2.5 13 5 7c.7-1.3 1.4-2 3-2"/><path d="M21.5 13 19 7c-.7-1.3-1.5-2-3-2"/>',
        'watch' => '<circle cx="12" cy="12" r="6"/><path d="M12 10v2l1.5 1.5"/><path d="m16.51 17.35-.35 3.83a2 2 0 0 1-2 1.82H9.83a2 2 0 0 1-2-1.82l-.35-3.83"/><path d="m7.49 6.65.35-3.83A2 2 0 0 1 9.83 1h4.35a2 2 0 0 1 2 1.82l.35 3.83"/>',
        'heel' => '<path d="M4 5c2 0 3.5 2 4.5 4.5L11 14h8a3 3 0 0 1 3 3v1H11.5L5.5 12"/><path d="M4 5v7"/><path d="M5.5 12 6 21"/>',
        'sneaker' => '<path d="M2 16V9l4 1 3-3 3 4 5 2 4 1a2 2 0 0 1 1 1.7V17H2z"/><path d="M2 20h20"/><path d="M8 11l1.5 1M10.5 9.5 12 11"/>',
        'handbag' => '<path d="M6 8h12l1.5 13h-15z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'gem' => '<path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/>',
        'cap' => '<path d="M3 15a9 9 0 0 1 18 0"/><path d="M2 15h13l7 2"/><path d="M12 6V4"/>',

        // Sports & outdoors
        'trophy' => '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
        'shuttlecock' => '<path d="M12 22a3 3 0 0 0 3-3v-1H9v1a3 3 0 0 0 3 3z"/><path d="M9 18 5 4l5 3 2-5 2 5 5-3-4 14"/>',
        'cricket' => '<path d="m3 21 3-3"/><path d="M6 18 17 7l3 3L9 21z"/><circle cx="6.5" cy="6.5" r="2.5"/>',
        'bicycle' => '<circle cx="18.5" cy="17.5" r="3.5"/><circle cx="5.5" cy="17.5" r="3.5"/><circle cx="15" cy="5" r="1"/><path d="M12 17.5V14l-3-3 4-3 2 3h2"/>',
        'football' => '<circle cx="12" cy="12" r="10"/><path d="m12 7 4.5 3.3-1.7 5.2H9.2L7.5 10.3z"/><path d="M12 7V2.5M16.5 10.3l4.2-1.4M14.8 15.5l2.6 3.7M9.2 15.5l-2.6 3.7M7.5 10.3 3.3 8.9"/>',
        'tent' => '<path d="M3.5 21 14 3"/><path d="M20.5 21 10 3"/><path d="M15.5 21 12 15l-3.5 6"/><path d="M2 21h20"/>',
        'waves' => '<path d="M2 6c.6.5 1.2 1 2.5 1C7 7 7 5 9.5 5c2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 12c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/><path d="M2 18c.6.5 1.2 1 2.5 1 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.3 0 1.9.5 2.5 1"/>',
        'stopwatch' => '<circle cx="12" cy="14" r="8"/><path d="M12 14v-4"/><path d="M10 2h4"/><path d="M12 2v4"/><path d="m19 7 1.5-1.5"/>',
        'jersey' => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/><path d="M10 11h4v5h-4z"/>',

        // Toys & games
        'teddy' => '<circle cx="12" cy="13" r="7"/><circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="15.5" r="2"/><path d="M9.5 11h.01M14.5 11h.01"/>',
        'dice' => '<rect width="18" height="18" x="3" y="3" rx="3"/><path d="M8 8h.01M16 8h.01M12 12h.01M8 16h.01M16 16h.01" stroke-width="3"/>',
        'blocks' => '<rect width="7" height="7" x="14" y="3" rx="1"/><path d="M10 21V8a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5a1 1 0 0 0-1-1H3"/>',
        'doll' => '<circle cx="12" cy="6" r="3.5"/><path d="M8.5 22 10 10h4l1.5 12z"/><path d="m7 14 3-4"/><path d="m17 14-3-4"/>',
        'abacus' => '<path d="M4 3v18M20 3v18"/><path d="M4 7h16M4 12h16M4 17h16"/><circle cx="8" cy="7" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="15" cy="17" r="1.3"/>',
        'kite' => '<path d="M12 2 19 9l-7 9-7-9z"/><path d="M12 2v16"/><path d="M5 9h14"/><path d="M12 18c0 2 2 2 2 4"/>',
        'puzzle' => '<path d="M15.39 4.39a1 1 0 0 0 1.68-.47 2.5 2.5 0 1 1 3.01 3.01 1 1 0 0 0-.47 1.68l1.68 1.68a2.41 2.41 0 0 1 0 3.42l-1.68 1.68a1 1 0 0 1-1.68-.47 2.5 2.5 0 1 0-3.01 3.01 1 1 0 0 1 .47 1.68l-1.68 1.68a2.41 2.41 0 0 1-3.42 0l-1.68-1.68a1 1 0 0 0-1.68.47 2.5 2.5 0 1 1-3.01-3.01 1 1 0 0 0 .47-1.68l-1.68-1.68a2.41 2.41 0 0 1 0-3.42l1.68-1.68a1 1 0 0 1 1.68.47 2.5 2.5 0 1 0 3.01-3.01 1 1 0 0 1-.47-1.68l1.68-1.68a2.41 2.41 0 0 1 3.42 0z"/>',
        'remote' => '<rect x="7" y="7" width="10" height="15" rx="2"/><path d="M12 7V3"/><path d="M8.5 4 12 2l3.5 2"/><circle cx="12" cy="12" r="1.5"/><path d="M10 17h4"/>',
        'truck' => '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>',

        // Clothing
        'tshirt' => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.57a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.57a2 2 0 0 0-1.34-2.23z"/>',
        'shirt' => '<path d="M8 3 4 5v16h16V5l-4-2"/><path d="m8 3 4 5 4-5"/><path d="M12 8v13"/><path d="M4 9h3M17 9h3"/>',
        'jacket' => '<path d="M8 3 4 6v15h5"/><path d="M16 3l4 3v15h-5"/><path d="m8 3 4 3 4-3"/><path d="M12 6v15"/><path d="M9 21h6"/><path d="M8 12v3M16 12v3"/>',
        'trousers' => '<path d="M6 2h12l1 20h-5l-2-12-2 12H5z"/><path d="M6 6h12"/>',
        'shorts' => '<path d="M5 5h14l1 12h-6l-2-6-2 6H4z"/><path d="M5 8h14"/>',
        'singlet' => '<path d="M8 3v2a4 4 0 0 0 8 0V3"/><path d="M8 3H6.5L5 9v12h14V9l-1.5-6H16"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/><path d="M19 3v4M17 5h4"/>',
        'kurta' => '<path d="M9 2 5 4l-2 6 3 1v11h12V11l3-1-2-6-4-2"/><path d="m9 2 3 3 3-3"/><path d="M12 5v6"/>',
        'salwar' => '<path d="M9 2 5 4l-2 6 3 1-1 11h14l-1-11 3-1-2-6-4-2"/><path d="m9 2 3 3 3-3"/><path d="M8 16h8"/>',
        'three-piece' => '<path d="M9 2 5 4l-2 6 3 1v11h12V11l3-1-2-6-4-2"/><path d="m9 2 3 3 3-3"/><path d="M5 4c3 4 11 4 14 0"/><path d="M19 4l2 12"/>',
        'saree' => '<path d="M9 2h5l-2 7 8 13H4l4-10z"/><path d="M12 9c3 0 6 1.5 8 4"/>',
        'abaya' => '<path d="M12 2a4 4 0 0 0-4 4v2L5 22h14L16 8V6a4 4 0 0 0-4-4z"/><path d="M10 7h4"/><path d="M12 11v11"/>',
        'hijab' => '<path d="M12 2a7 7 0 0 0-7 7v3c0 3 1 5 3 6.5L6.5 22h11L16 18.5c2-1.5 3-3.5 3-6.5V9a7 7 0 0 0-7-7z"/><path d="M12 6a3.5 4 0 1 0 0 8 3.5 4 0 1 0 0-8z"/>',
        'dress' => '<path d="M9 2h6l-1 5 5 15H5l5-15z"/><path d="M8.5 9h7"/>',
        'blouse' => '<path d="M8 3c0 2 1.8 3 4 3s4-1 4-3l4 3-2 4-2-1v12H8V9l-2 1-2-4z"/>',
        'tie' => '<path d="M10 2h4l-1 3 2 12-3 5-3-5 2-12z"/><path d="M11 5h2"/>',
    ];

    /** The icon's name for a category called `$name`. */
    public static function key(string $name): string
    {
        $lower = mb_strtolower(trim($name));

        foreach (self::RULES as [$pattern, $icon]) {
            if (preg_match('/\b(?:'.$pattern.')/u', $lower) === 1) {
                return $icon;
            }
        }

        return self::FALLBACK;
    }

    /** The SVG for a category called `$name`, ready to print. */
    public static function svg(string $name): string
    {
        return self::draw(self::key($name));
    }

    /** The SVG for the icon called `$key`. */
    public static function draw(string $key): string
    {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            .(self::ICONS[$key] ?? self::ICONS[self::FALLBACK])
            .'</svg>';
    }

    /**
     * Every icon's name, for the tests.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::ICONS);
    }

    /**
     * Every icon a rule can choose, for the tests.
     *
     * @return list<string>
     */
    public static function chosen(): array
    {
        return array_values(array_unique(array_column(self::RULES, 1)));
    }
}
