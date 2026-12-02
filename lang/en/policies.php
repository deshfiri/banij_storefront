<?php

/*
 * The shop's standard policy pages. `:shop` is the shop's name and `:contact` its
 * contact details (email / phone), filled in when the page is drawn.
 */
return [
    'privacy' => [
        'intro' => 'This policy explains what :shop collects when you shop with us, why we collect it, and how we keep it safe.',
        'sections' => [
            ['What we collect', 'The details you give us to place and deliver an order: your name, mobile number, delivery address and, if you choose, your email address. If you create an account, we also keep your password (stored encrypted, never readable) and the addresses you save.'],
            ['How we use it', 'Only to process, deliver and support your orders, to let you follow them, and to contact you about them. We do not sell your personal information to anyone.'],
            ['Who we share it with', 'With the delivery partner who brings your order, and with the payment provider when you pay online — only the details they need to do that job.'],
            ['Cookies', 'We use a few essential cookies to keep your cart, your language choice and your sign-in working. We do not use advertising cookies.'],
            ['Your choices', 'You can update your details from your account at any time, or contact us to ask what we hold about you or to have it removed.'],
            ['Contact us', 'Questions about your privacy? Reach us at :contact.'],
        ],
    ],

    'terms' => [
        'intro' => 'By using the :shop website and placing an order, you agree to these terms.',
        'sections' => [
            ['Orders', 'Your order is confirmed once we accept it. We may cancel an order if an item is no longer available or a price was shown in error; if you have already paid, you will be refunded in full.'],
            ['Prices and payment', 'Prices are shown in Bangladeshi Taka (৳). The final total, including delivery, is shown for you to confirm before you place your order.'],
            ['Delivery', 'We deliver to the address you give us, so please make sure it and your mobile number are correct. See our Delivery & Return Policy for details.'],
            ['Returns', 'If something is not right, you can ask to return it as described in our Delivery & Return Policy.'],
            ['Your account', 'Please keep your password private. You are responsible for orders placed from your account.'],
            ['Using the site', 'Please do not misuse the site or try to interfere with how it works. Product photos are for illustration and colours may vary slightly from screen to screen.'],
            ['Changes', 'We may update these terms from time to time. The version on this page applies to orders placed while it is shown.'],
            ['Contact us', 'Questions about these terms? Reach us at :contact.'],
        ],
    ],

    'delivery' => [
        'intro' => 'How :shop delivers your order, and what to do if something is not right.',
        'sections' => [
            ['Where we deliver', 'We deliver across Bangladesh. The delivery charge depends on your district and is shown at checkout before you place your order.'],
            ['When it arrives', 'Most orders are on their way within a few working days. You can follow your order at every step from its page or from Track order.'],
            ['Receiving your order', 'Please check your parcel when it arrives. If anything is damaged or missing, tell the delivery person and contact us as soon as you can.'],
            ['Cash on delivery', 'Where it is offered, you pay in cash when your order arrives. We may ask you to confirm a cash-on-delivery order with a code sent to your mobile.'],
            ['Returns', 'If something is not right, you can ask to return it from your order\'s page while the return option is shown there. Items should be unused, with their tags and original packaging.'],
            ['Refunds', 'Once a returned item has arrived and been checked, we refund you to your original payment method, or as agreed with you for a cash-on-delivery order.'],
            ['Contact us', 'Need help with a delivery or a return? Reach us at :contact.'],
        ],
    ],
];
