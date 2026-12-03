<?php
/**
 * Home page section types and their ready-made designs (templates).
 * Each type can be on the page once. A template decides the layout and, for some types, how many items show.
 * Add a design here and a matching branch in components/sections/<type>.php.
 */
return [
    'CAROUSEL' => [
        'label' => 'Carousel', 'icon' => 'layers',
        'description' => 'Slides with a photo, a video or a product, each with its own buttons and animation.',
        'templates' => [
            'full-bleed' => ['label' => 'Full screen', 'description' => 'Edge to edge, text over the media.'],
            'split' => ['label' => 'Split', 'description' => 'Text on one side, media on the other.'],
            'framed' => ['label' => 'Framed', 'description' => 'A rounded card with breathing room around it.'],
        ],
        'defaults' => ['settings' => ['autoplay' => true, 'show_dots' => true]],
    ],
    'FEATURED' => [
        'label' => 'Featured products', 'icon' => 'star',
        'description' => 'Products you pick, with your own photo and a short line for each.',
        'templates' => [
            'duo' => ['label' => 'Two large', 'description' => 'Two products, big photos.', 'count' => 2],
            'trio' => ['label' => 'Three cards', 'description' => 'Three products in a row.', 'count' => 3],
            'grid-4' => ['label' => 'Four cards', 'description' => 'Four products in a row.', 'count' => 4],
            'spotlight' => ['label' => 'Spotlight', 'description' => 'One big product beside three smaller ones.', 'count' => 4],
            'showcase-6' => ['label' => 'Six small', 'description' => 'Six products in two rows.', 'count' => 6],
        ],
        'defaults' => ['heading' => 'Featured this week', 'subheading' => 'Picked by the scholars from today\'s bake'],
    ],
    'MENU' => [
        'label' => 'Full menu', 'icon' => 'menu-book',
        'description' => 'The whole menu with live availability from the inventory. Only the design can change; items come from the Menu page.',
        'templates' => [
            'tabs' => ['label' => 'Category tabs', 'description' => 'One category at a time, with photos.'],
            'board' => ['label' => 'Menu board', 'description' => 'Every category as a printed-menu list with prices.'],
            'cards' => ['label' => 'All cards', 'description' => 'Every product as a photo card, grouped by category.'],
        ],
        'defaults' => ['heading' => 'The full menu', 'subheading' => 'Live from the counter'],
    ],
    'ABOUT' => [
        'label' => 'About us', 'icon' => 'info',
        'description' => 'Who runs Passion, with a photo and a few lines.',
        'templates' => [
            'split-image' => ['label' => 'Photo beside text', 'description' => 'A large photo next to the story.'],
            'centered' => ['label' => 'Centered story', 'description' => 'Text in the middle, photo below.'],
            'stats-band' => ['label' => 'Story with numbers', 'description' => 'The story with three numbers underneath.'],
        ],
        'defaults' => ['heading' => 'About Passion', 'body' => 'Tell visitors who you are.', 'image_path' => 'assets/images/passion-facility.jpg',
            'settings' => ['stats' => [['9', 'scholars this batch'], ['64', 'items on the menu'], ['6', 'months of training']]]],
    ],
    'EVENTS' => [
        'label' => 'Events', 'icon' => 'calendar',
        'description' => 'Workshops, bake sales and holiday pre-orders. Past events hide themselves.',
        'templates' => [
            'cards' => ['label' => 'Cards', 'description' => 'Each event as a card with a photo.'],
            'timeline' => ['label' => 'Timeline', 'description' => 'A dated list down the page.'],
            'banner' => ['label' => 'Next event banner', 'description' => 'The next event large, the rest listed.'],
        ],
        'defaults' => ['heading' => 'Coming up', 'subheading' => 'Workshops, bake sales and pre-orders'],
    ],
    'VISIT' => [
        'label' => 'Visit us', 'icon' => 'pin',
        'description' => 'Hours, address and contact, from Settings.',
        'templates' => [
            'hours-map' => ['label' => 'Hours and map', 'description' => 'Hours and address beside a map.'],
            'compact' => ['label' => 'Compact strip', 'description' => 'One line of hours, address and phone.'],
        ],
        'defaults' => ['heading' => 'Visit Passion', 'subheading' => 'Inside the La Rose Noire compound'],
    ],
    'REVIEWS' => [
        'label' => 'Reviews', 'icon' => 'star',
        'description' => 'What customers wrote when they rated their orders (4 stars and up, when they allowed it).',
        'templates' => [
            'quotes' => ['label' => 'Three quotes', 'description' => 'Three reviews side by side.', 'count' => 3],
            'wall' => ['label' => 'Review wall', 'description' => 'Six reviews in a grid.', 'count' => 6],
            'single' => ['label' => 'One big quote', 'description' => 'The best review, large.', 'count' => 1],
        ],
        'defaults' => ['heading' => 'What customers say', 'subheading' => 'From rated orders', 'settings' => ['min_rating' => 4]],
    ],
    'STEPS' => [
        'label' => 'How to order', 'icon' => 'steps',
        'description' => 'The steps to order online, 2 to 6 of them, each with an icon, a title and a short line, plus a button to start ordering.',
        'templates' => [
            'cards' => ['label' => 'Numbered cards', 'description' => 'Each step as a card in one row.'],
            'path' => ['label' => 'Connected path', 'description' => 'Round icons joined by a line.'],
            'list' => ['label' => 'Heading beside a list', 'description' => 'The heading and button on the left, the steps listed on the right.'],
        ],
        'defaults' => ['heading' => 'How to order', 'subheading' => 'From our counter to you in a few easy steps', 'settings' => [
            'button_label' => 'Start your order',
            'steps' => [
                ['icon' => 'menu-book', 'title' => 'Pick from the menu', 'text' => 'Choose your bread, pastries and coffee, with sizes and add-ons. The menu shows what is ready now.'],
                ['icon' => 'truck', 'title' => 'Choose how you get it', 'text' => 'Pick it up, eat in, or have a runner bring it to your room in La Rose Noire. We also deliver around Pampanga.'],
                ['icon' => 'cash', 'title' => 'Pay your way', 'text' => 'Pay in cash when you get your order, or pay online when you check out.'],
                ['icon' => 'chat', 'title' => 'Track your order', 'text' => 'Follow each step live and chat with the café. Give your order ID at the counter.'],
            ],
        ]],
    ],
    'CALENDAR' => [
        'label' => 'Calendar', 'icon' => 'calendar',
        'description' => 'Which days the café is open, closed or open half a day, and why. It comes from the calendar in Settings.',
        'templates' => [
            'month' => ['label' => 'Month calendar', 'description' => 'A month at a time, with arrows to see the next months.'],
            'list' => ['label' => 'Upcoming changes', 'description' => 'Only the coming days that differ from the usual hours, listed with their reasons.'],
        ],
        'defaults' => ['heading' => 'When we\'re open', 'subheading' => 'Our calendar, with closed days and half days'],
    ],
    'GALLERY' => [
        'label' => 'Gallery', 'icon' => 'image',
        'description' => 'Photos from the café, the kitchen and events.',
        'templates' => [
            'mosaic' => ['label' => 'Mosaic', 'description' => 'Mixed sizes, one large photo.'],
            'grid' => ['label' => 'Even grid', 'description' => 'Same-size squares.'],
            'strip' => ['label' => 'Scrolling strip', 'description' => 'One row you swipe through.'],
        ],
        'defaults' => ['heading' => 'From the counter'],
    ],
];
