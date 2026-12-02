<?php

namespace App\Support\Gallery;

use App\Support\Flows\FlowTemplates;

/**
 * Built-in gallery content: message templates (industries x use cases + festivals) in English,
 * Hindi and Hinglish, with poll / numbered-menu variants, and the starter flows. Synced into
 * gallery_items by slug (admins can edit, hide or add items; a sync never overwrites edits).
 */
class GalleryCatalog
{
    public const LANGS = ['en' => 'English', 'hi' => 'हिन्दी', 'hinglish' => 'Hinglish'];

    public const INDUSTRIES = [
        'all' => 'All businesses', 'retail' => 'Retail & e-commerce', 'restaurant' => 'Restaurants & food', 'salon' => 'Salon & spa',
        'clinic' => 'Clinics & healthcare', 'education' => 'Education & coaching', 'realestate' => 'Real estate', 'travel' => 'Travel & tours',
        'fitness' => 'Gym & fitness', 'auto' => 'Automobile', 'finance' => 'Finance & insurance', 'hotel' => 'Hotels & stays',
        'jewellery' => 'Jewellery', 'pharmacy' => 'Pharmacy', 'services' => 'Home services & repair', 'events' => 'Events & weddings',
    ];

    public const CATEGORIES = [
        'welcome' => 'Welcome', 'offer' => 'Offers & promotions', 'reminder' => 'Reminders', 'order_update' => 'Order updates',
        'appointment' => 'Appointments', 'payment' => 'Payments', 'follow_up' => 'Follow-up', 'feedback' => 'Feedback',
        'festival' => 'Festivals', 'menu' => 'Menus & catalogs', 'announcement' => 'Announcements',
    ];

    /** @return list<array<string, mixed>> rows for gallery_items */
    public static function templates(): array
    {
        $rows = [];
        // [slug, industry, category, title, type, media, [en, hi, hinglish]]
        foreach (self::messages() as [$slug, $industry, $category, $title, $type, $media, $text]) {
            $rows[] = self::row('template', $slug, $industry, $category, $title, $type, $media, [
                'en' => ['body' => $text[0]], 'hi' => ['body' => $text[1]], 'hinglish' => ['body' => $text[2]],
            ]);
        }
        // Polls: [slug, industry, category, title, [lang => [question, options[]]]]
        foreach (self::polls() as [$slug, $industry, $category, $title, $langs]) {
            $rows[] = self::row('template', $slug, $industry, $category, $title, 'poll', null, array_map(
                fn ($q) => ['body' => null, 'payload' => ['question' => $q[0], 'options' => $q[1], 'selectable' => 1]],
                $langs,
            ), 'poll');
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public static function flows(): array
    {
        $rows = [];
        $locale = app()->getLocale();
        try {
            app()->setLocale('en');
            $en = FlowTemplates::all();
            app()->setLocale('hi');
            $hi = FlowTemplates::all();
        } finally {
            app()->setLocale($locale);
        }
        $meta = ['lead' => ['all', 'follow_up'], 'appointment' => ['clinic', 'appointment'], 'order' => ['retail', 'order_update'], 'faq' => ['all', 'welcome'],
            'feedback' => ['all', 'feedback'], 'catalog' => ['retail', 'menu'], 'support' => ['all', 'follow_up'], 'event' => ['events', 'announcement']];
        $i = 0;
        foreach ($en as $key => $tpl) {
            $rows[] = [...self::row('flow', 'flow-'.$key, $meta[$key][0] ?? 'all', $meta[$key][1] ?? 'welcome', $tpl['name'], 'flow', null, [
                'en' => ['trigger' => $tpl['trigger'], 'graph' => $tpl['graph']],
                'hi' => ['trigger' => $hi[$key]['trigger'], 'graph' => $hi[$key]['graph']],
            ]), 'description' => $tpl['description'], 'sort' => $i++];
        }

        return $rows;
    }

    /** @param array<string, mixed> $content */
    private static function row(string $kind, string $slug, string $industry, string $category, string $title, string $type, ?string $media, array $content, string $format = 'message'): array
    {
        preg_match_all('/\{\{\s*([\w.]+)/', json_encode($content, JSON_UNESCAPED_UNICODE) ?: '', $m);

        return [
            'kind' => $kind, 'slug' => $slug, 'industry' => $industry, 'category' => $category, 'title' => $title, 'description' => null,
            'type' => $type, 'media_type' => $media, 'format' => $media ? 'media' : $format, 'content' => $content,
            'variables' => array_values(array_unique($m[1])), 'is_active' => true, 'sort' => 0,
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: ?string, 6: array{0: string, 1: string, 2: string}}> */
    private static function messages(): array
    {
        return [
            // Retail & e-commerce
            ['retail-welcome', 'retail', 'welcome', 'New customer welcome', 'text', null, [
                "Hi {{first_name|there}}! 👋 Welcome to {{custom.store|our store}}.\nReply *CATALOG* to see our latest collection or *HELP* to talk to us.",
                "नमस्ते {{first_name|जी}}! 👋 {{custom.store|हमारे स्टोर}} में आपका स्वागत है।\nनया कलेक्शन देखने के लिए *CATALOG* लिखें, मदद के लिए *HELP*।",
                "Hi {{first_name|ji}}! 👋 {{custom.store|Hamare store}} mein aapka swagat hai.\nNaya collection dekhne ke liye *CATALOG* likhiye, help ke liye *HELP*.",
            ]],
            ['retail-sale', 'retail', 'offer', 'Sale announcement', 'image', 'image', [
                "🛍️ *SALE IS LIVE!* Flat {{custom.discount|30}}% off on the new collection.\nOnly till {{custom.end_date|Sunday}}. Shop now: {{custom.link|(your link)}}",
                "🛍️ *सेल शुरू!* नए कलेक्शन पर सीधा {{custom.discount|30}}% छूट।\nसिर्फ़ {{custom.end_date|रविवार}} तक। अभी खरीदें: {{custom.link|(आपका लिंक)}}",
                "🛍️ *SALE LIVE hai!* New collection par flat {{custom.discount|30}}% off.\nSirf {{custom.end_date|Sunday}} tak. Abhi shop karein: {{custom.link|(your link)}}",
            ]],
            ['retail-order-shipped', 'retail', 'order_update', 'Order shipped', 'text', null, [
                "Hi {{first_name|there}}, your order *{{custom.order_id|#}}* has been shipped! 🚚\nTrack it here: {{custom.tracking_link|(tracking link)}}",
                "नमस्ते {{first_name|जी}}, आपका ऑर्डर *{{custom.order_id|#}}* भेज दिया गया है! 🚚\nयहाँ ट्रैक करें: {{custom.tracking_link|(ट्रैकिंग लिंक)}}",
                "Hi {{first_name|ji}}, aapka order *{{custom.order_id|#}}* ship ho gaya hai! 🚚\nYahan track karein: {{custom.tracking_link|(tracking link)}}",
            ]],
            ['retail-cart', 'retail', 'reminder', 'Abandoned cart reminder', 'text', null, [
                "Hi {{first_name|there}}, you left something in your cart 🛒\nComplete your order today and get free delivery: {{custom.link|(cart link)}}",
                "नमस्ते {{first_name|जी}}, आपकी कार्ट में कुछ सामान रह गया है 🛒\nआज ऑर्डर पूरा करें और फ्री डिलीवरी पाएँ: {{custom.link|(कार्ट लिंक)}}",
                "Hi {{first_name|ji}}, aapki cart mein kuch reh gaya hai 🛒\nAaj order complete karein aur free delivery paayein: {{custom.link|(cart link)}}",
            ]],
            // Restaurants & food
            ['restaurant-welcome', 'restaurant', 'welcome', 'Welcome + order on WhatsApp', 'text', null, [
                "Hi {{first_name|there}}! 🍽️ Thanks for messaging {{custom.restaurant|us}}.\nReply *MENU* for today's menu or send your order directly here.",
                "नमस्ते {{first_name|जी}}! 🍽️ {{custom.restaurant|हमें}} मैसेज करने के लिए धन्यवाद।\nआज का मेन्यू देखने के लिए *MENU* लिखें या सीधे यहीं ऑर्डर भेजें।",
                "Hi {{first_name|ji}}! 🍽️ {{custom.restaurant|Humein}} message karne ke liye thanks.\nAaj ka menu dekhne ke liye *MENU* likhiye ya seedha yahin order bhejiye.",
            ]],
            ['restaurant-offer', 'restaurant', 'offer', "Today's special", 'image', 'image', [
                "😋 *Today's special:* {{custom.dish|Paneer Tikka Thali}} at just ₹{{custom.price|199}}!\nOrder before 9 pm for free delivery. Reply *ORDER* to book.",
                "😋 *आज का स्पेशल:* {{custom.dish|पनीर टिक्का थाली}} सिर्फ़ ₹{{custom.price|199}} में!\nरात 9 बजे से पहले ऑर्डर करें, डिलीवरी फ्री। बुक करने के लिए *ORDER* लिखें।",
                "😋 *Aaj ka special:* {{custom.dish|Paneer Tikka Thali}} sirf ₹{{custom.price|199}} mein!\n9 baje se pehle order karein, delivery free. Book karne ke liye *ORDER* likhiye.",
            ]],
            ['restaurant-table', 'restaurant', 'reminder', 'Table booking reminder', 'text', null, [
                "Hi {{first_name|there}}, reminder: your table for {{custom.guests|2}} is booked today at {{custom.time|8 pm}}. 🍷\nReply *CHANGE* if you need to reschedule.",
                "नमस्ते {{first_name|जी}}, याद दिला दें: आज {{custom.time|रात 8 बजे}} {{custom.guests|2}} लोगों के लिए आपकी टेबल बुक है। 🍷\nबदलाव के लिए *CHANGE* लिखें।",
                "Hi {{first_name|ji}}, reminder: aaj {{custom.time|8 pm}} par {{custom.guests|2}} logon ke liye aapki table booked hai. 🍷\nChange karna ho to *CHANGE* likhiye.",
            ]],
            ['restaurant-menu', 'restaurant', 'menu', 'Numbered menu', 'text', null, [
                "🍽️ *Our menu* (reply with a number)\n1. Starters\n2. Main course\n3. Thalis & combos\n4. Desserts & drinks\n5. Talk to us",
                "🍽️ *हमारा मेन्यू* (नंबर लिखकर भेजें)\n1. स्टार्टर\n2. मेन कोर्स\n3. थाली और कॉम्बो\n4. मिठाई और ड्रिंक्स\n5. हमसे बात करें",
                "🍽️ *Hamara menu* (number likh kar bhejiye)\n1. Starters\n2. Main course\n3. Thali aur combos\n4. Desserts aur drinks\n5. Humse baat karein",
            ]],
            // Salon & spa
            ['salon-welcome', 'salon', 'welcome', 'Salon welcome', 'text', null, [
                "Hi {{first_name|there}}! 💇 Welcome to {{custom.salon|our salon}}.\nReply *BOOK* to get an appointment or *PRICES* for our rate list.",
                "नमस्ते {{first_name|जी}}! 💇 {{custom.salon|हमारे सैलून}} में आपका स्वागत है।\nअपॉइंटमेंट के लिए *BOOK* और रेट लिस्ट के लिए *PRICES* लिखें।",
                "Hi {{first_name|ji}}! 💇 {{custom.salon|Hamare salon}} mein swagat hai.\nAppointment ke liye *BOOK* aur rate list ke liye *PRICES* likhiye.",
            ]],
            ['salon-appointment', 'salon', 'appointment', 'Appointment reminder', 'text', null, [
                "Hi {{first_name|there}}, see you tomorrow at {{custom.time|11 am}} for your {{custom.service|appointment}}! ✨\nReply *1* to confirm or *2* to reschedule.",
                "नमस्ते {{first_name|जी}}, कल {{custom.time|सुबह 11 बजे}} आपकी {{custom.service|अपॉइंटमेंट}} है! ✨\nपक्का करने के लिए *1*, समय बदलने के लिए *2* लिखें।",
                "Hi {{first_name|ji}}, kal {{custom.time|11 am}} par aapki {{custom.service|appointment}} hai! ✨\nConfirm ke liye *1*, reschedule ke liye *2* likhiye.",
            ]],
            ['salon-offer', 'salon', 'offer', 'Weekday offer', 'image', 'image', [
                "💅 *Weekday glow offer:* {{custom.discount|20}}% off on all facials, Mon–Thu.\nBook your slot: reply *BOOK*.",
                "💅 *वीकडे ग्लो ऑफ़र:* सोम–गुरु सभी फेशियल पर {{custom.discount|20}}% छूट।\nस्लॉट बुक करने के लिए *BOOK* लिखें।",
                "💅 *Weekday glow offer:* Mon–Thu sabhi facials par {{custom.discount|20}}% off.\nSlot book karne ke liye *BOOK* likhiye.",
            ]],
            ['salon-services-menu', 'salon', 'menu', 'Services menu', 'text', null, [
                "✨ *Choose a service* (reply with a number)\n1. Haircut & styling\n2. Facial & clean-up\n3. Hair colour & spa\n4. Bridal packages\n5. Talk to us",
                "✨ *सेवा चुनें* (नंबर लिखें)\n1. हेयरकट और स्टाइलिंग\n2. फेशियल और क्लीन-अप\n3. हेयर कलर और स्पा\n4. ब्राइडल पैकेज\n5. हमसे बात करें",
                "✨ *Service chuniye* (number likhiye)\n1. Haircut aur styling\n2. Facial aur clean-up\n3. Hair colour aur spa\n4. Bridal packages\n5. Humse baat karein",
            ]],
            // Clinics & healthcare
            ['clinic-welcome', 'clinic', 'welcome', 'Clinic welcome', 'text', null, [
                "Hello {{first_name|there}}, thank you for contacting {{custom.clinic|our clinic}}. 🩺\nReply *APPOINTMENT* to book a visit. For emergencies please call {{custom.phone|(phone)}}.",
                "नमस्ते {{first_name|जी}}, {{custom.clinic|हमारे क्लिनिक}} से संपर्क करने के लिए धन्यवाद। 🩺\nअपॉइंटमेंट के लिए *APPOINTMENT* लिखें। इमरजेंसी में {{custom.phone|(फ़ोन)}} पर कॉल करें।",
                "Namaste {{first_name|ji}}, {{custom.clinic|hamare clinic}} se contact karne ke liye dhanyavaad. 🩺\nAppointment ke liye *APPOINTMENT* likhiye. Emergency mein {{custom.phone|(phone)}} par call karein.",
            ]],
            ['clinic-appointment', 'clinic', 'appointment', 'Appointment confirmation', 'text', null, [
                "✅ Appointment confirmed with {{custom.doctor|the doctor}} on {{custom.date|(date)}} at {{custom.time|(time)}}.\nPlease bring previous reports. Reply *CANCEL* to cancel.",
                "✅ {{custom.doctor|डॉक्टर}} के साथ {{custom.date|(तारीख़)}} को {{custom.time|(समय)}} पर आपकी अपॉइंटमेंट पक्की है।\nपुरानी रिपोर्ट साथ लाएँ। रद्द करने के लिए *CANCEL* लिखें।",
                "✅ {{custom.doctor|Doctor}} ke saath {{custom.date|(date)}} ko {{custom.time|(time)}} par appointment confirm hai.\nPurani reports saath laayein. Cancel ke liye *CANCEL* likhiye.",
            ]],
            ['clinic-followup', 'clinic', 'follow_up', 'Follow-up check-in', 'text', null, [
                "Hi {{first_name|there}}, how are you feeling after your visit? 🙏\nYour follow-up is due on {{custom.date|(date)}}. Reply *BOOK* to schedule it.",
                "नमस्ते {{first_name|जी}}, अब आप कैसा महसूस कर रहे हैं? 🙏\nआपका फॉलो-अप {{custom.date|(तारीख़)}} को है। समय तय करने के लिए *BOOK* लिखें।",
                "Hi {{first_name|ji}}, ab aap kaisa feel kar rahe hain? 🙏\nAapka follow-up {{custom.date|(date)}} ko hai. Schedule karne ke liye *BOOK* likhiye.",
            ]],
            // Education & coaching
            ['education-welcome', 'education', 'welcome', 'Course enquiry reply', 'text', null, [
                "Hi {{first_name|there}}! 📚 Thanks for your interest in {{custom.course|our courses}}.\nReply *1* for fees, *2* for batch timings, *3* for a free demo class.",
                "नमस्ते {{first_name|जी}}! 📚 {{custom.course|हमारे कोर्स}} में रुचि के लिए धन्यवाद।\nफ़ीस के लिए *1*, बैच टाइमिंग के लिए *2*, फ्री डेमो क्लास के लिए *3* लिखें।",
                "Hi {{first_name|ji}}! 📚 {{custom.course|Hamare courses}} mein interest ke liye thanks.\nFees ke liye *1*, batch timing ke liye *2*, free demo class ke liye *3* likhiye.",
            ]],
            ['education-admission', 'education', 'offer', 'Admissions open', 'image', 'image', [
                "🎓 *Admissions open* for the {{custom.batch|new batch}} starting {{custom.date|1st of next month}}.\nEarly-bird fee discount till {{custom.deadline|this Sunday}}. Reply *JOIN* to reserve a seat.",
                "🎓 {{custom.date|अगले महीने की 1 तारीख़}} से शुरू होने वाले {{custom.batch|नए बैच}} के लिए *एडमिशन शुरू*।\n{{custom.deadline|इस रविवार}} तक अर्ली-बर्ड छूट। सीट के लिए *JOIN* लिखें।",
                "🎓 {{custom.date|Next month 1 tareekh}} se shuru {{custom.batch|naye batch}} ke liye *admissions open*.\n{{custom.deadline|Is Sunday}} tak early-bird discount. Seat ke liye *JOIN* likhiye.",
            ]],
            ['education-fee', 'education', 'payment', 'Fee reminder', 'text', null, [
                "Dear {{first_name|parent}}, a gentle reminder that the fee of ₹{{custom.amount|(amount)}} is due on {{custom.due_date|(date)}}.\nPay here: {{custom.link|(payment link)}}",
                "प्रिय {{first_name|अभिभावक}}, ₹{{custom.amount|(राशि)}} की फ़ीस {{custom.due_date|(तारीख़)}} तक जमा करनी है।\nयहाँ भुगतान करें: {{custom.link|(पेमेंट लिंक)}}",
                "Dear {{first_name|parent}}, ₹{{custom.amount|(amount)}} ki fees {{custom.due_date|(date)}} tak due hai.\nYahan pay karein: {{custom.link|(payment link)}}",
            ]],
            // Real estate
            ['realestate-welcome', 'realestate', 'welcome', 'Property enquiry reply', 'text', null, [
                "Hi {{first_name|there}}! 🏠 Thanks for enquiring about {{custom.project|our project}}.\nAre you looking for *1* 2 BHK, *2* 3 BHK or *3* a plot? Reply with a number.",
                "नमस्ते {{first_name|जी}}! 🏠 {{custom.project|हमारे प्रोजेक्ट}} के बारे में पूछने के लिए धन्यवाद।\nआपको *1* 2 BHK, *2* 3 BHK या *3* प्लॉट चाहिए? नंबर लिखें।",
                "Hi {{first_name|ji}}! 🏠 {{custom.project|Hamare project}} ke baare mein enquiry ke liye thanks.\nAapko *1* 2 BHK, *2* 3 BHK ya *3* plot chahiye? Number likhiye.",
            ]],
            ['realestate-launch', 'realestate', 'offer', 'New launch with photos', 'image', 'image', [
                "🏙️ *New launch:* {{custom.project|(project name)}}, {{custom.location|(location)}}.\nStarting ₹{{custom.price|45 lakh}}. Site visit this weekend? Reply *VISIT*.",
                "🏙️ *नया लॉन्च:* {{custom.project|(प्रोजेक्ट)}}, {{custom.location|(लोकेशन)}}।\nकीमत ₹{{custom.price|45 लाख}} से। इस वीकेंड साइट विज़िट? *VISIT* लिखें।",
                "🏙️ *New launch:* {{custom.project|(project name)}}, {{custom.location|(location)}}.\n₹{{custom.price|45 lakh}} se shuru. Is weekend site visit? *VISIT* likhiye.",
            ]],
            ['realestate-visit', 'realestate', 'reminder', 'Site visit reminder', 'text', null, [
                "Hi {{first_name|there}}, your site visit is on {{custom.date|(date)}} at {{custom.time|(time)}}. 📍 Location: {{custom.map|(map link)}}\nOur executive {{custom.agent|(name)}} will meet you.",
                "नमस्ते {{first_name|जी}}, आपकी साइट विज़िट {{custom.date|(तारीख़)}} को {{custom.time|(समय)}} पर है। 📍 लोकेशन: {{custom.map|(मैप लिंक)}}\nहमारे एग्ज़िक्यूटिव {{custom.agent|(नाम)}} आपसे मिलेंगे।",
                "Hi {{first_name|ji}}, aapki site visit {{custom.date|(date)}} ko {{custom.time|(time)}} par hai. 📍 Location: {{custom.map|(map link)}}\nHamare executive {{custom.agent|(name)}} aapse milenge.",
            ]],
            // Travel
            ['travel-welcome', 'travel', 'welcome', 'Trip enquiry reply', 'text', null, [
                "Hi {{first_name|there}}! ✈️ Where would you like to go?\nTell us your destination, dates and number of travellers and we'll send the best packages.",
                "नमस्ते {{first_name|जी}}! ✈️ आप कहाँ घूमना चाहेंगे?\nजगह, तारीख़ और यात्रियों की संख्या बताइए, हम बेहतरीन पैकेज भेजेंगे।",
                "Hi {{first_name|ji}}! ✈️ Aap kahan ghoomna chahenge?\nDestination, dates aur kitne log, bataiye. Hum best packages bhejenge.",
            ]],
            ['travel-package', 'travel', 'offer', 'Holiday package', 'image', 'image', [
                "🏝️ *{{custom.destination|Goa}} 3N/4D* from ₹{{custom.price|14,999}} per person.\nHotel + breakfast + sightseeing. Limited seats! Reply *BOOK*.",
                "🏝️ *{{custom.destination|गोवा}} 3 रात/4 दिन* सिर्फ़ ₹{{custom.price|14,999}} प्रति व्यक्ति।\nहोटल + नाश्ता + घूमना। सीटें सीमित! *BOOK* लिखें।",
                "🏝️ *{{custom.destination|Goa}} 3N/4D* sirf ₹{{custom.price|14,999}} per person.\nHotel + breakfast + sightseeing. Limited seats! *BOOK* likhiye.",
            ]],
            ['travel-docs', 'travel', 'reminder', 'Travel documents reminder', 'document', 'document', [
                "Hi {{first_name|there}}, your trip starts on {{custom.date|(date)}}! 🧳\nAttached: your itinerary and tickets. Please carry a photo ID.",
                "नमस्ते {{first_name|जी}}, आपकी यात्रा {{custom.date|(तारीख़)}} से शुरू है! 🧳\nसाथ में: आपका यात्रा-कार्यक्रम और टिकट। फ़ोटो ID साथ रखें।",
                "Hi {{first_name|ji}}, aapki trip {{custom.date|(date)}} se shuru hai! 🧳\nAttached: itinerary aur tickets. Photo ID saath rakhiye.",
            ]],
            // Gym & fitness
            ['fitness-welcome', 'fitness', 'welcome', 'Trial class welcome', 'text', null, [
                "Hi {{first_name|there}}! 💪 Welcome to {{custom.gym|our gym}}.\nYour free trial session is ready. Reply *TRIAL* with your preferred time.",
                "नमस्ते {{first_name|जी}}! 💪 {{custom.gym|हमारे जिम}} में आपका स्वागत है।\nआपका फ्री ट्रायल सेशन तैयार है। पसंदीदा समय के साथ *TRIAL* लिखें।",
                "Hi {{first_name|ji}}! 💪 {{custom.gym|Hamare gym}} mein swagat hai.\nAapka free trial session ready hai. Pasand ka time likh kar *TRIAL* bhejiye.",
            ]],
            ['fitness-renewal', 'fitness', 'payment', 'Membership renewal', 'text', null, [
                "Hi {{first_name|there}}, your membership ends on {{custom.end_date|(date)}}. 🏋️\nRenew this week and get {{custom.bonus|1 month}} free! Reply *RENEW*.",
                "नमस्ते {{first_name|जी}}, आपकी मेंबरशिप {{custom.end_date|(तारीख़)}} को ख़त्म हो रही है। 🏋️\nइस हफ़्ते रिन्यू करें और {{custom.bonus|1 महीना}} फ्री पाएँ! *RENEW* लिखें।",
                "Hi {{first_name|ji}}, aapki membership {{custom.end_date|(date)}} ko khatam ho rahi hai. 🏋️\nIs hafte renew karein aur {{custom.bonus|1 month}} free paayein! *RENEW* likhiye.",
            ]],
            ['fitness-missed', 'fitness', 'follow_up', 'We miss you', 'text', null, [
                "Hey {{first_name|there}}, we haven't seen you in a while! 🏃\nYour goals are waiting. Come back this week, your trainer has a new plan for you.",
                "{{first_name|जी}}, काफ़ी दिनों से आप नहीं आए! 🏃\nआपके गोल इंतज़ार कर रहे हैं। इस हफ़्ते आइए, ट्रेनर ने आपके लिए नया प्लान बनाया है।",
                "Hey {{first_name|ji}}, kaafi din se aap nahi aaye! 🏃\nAapke goals wait kar rahe hain. Is hafte aaiye, trainer ne naya plan banaya hai.",
            ]],
            // Automobile
            ['auto-service', 'auto', 'reminder', 'Service due reminder', 'text', null, [
                "Hi {{first_name|there}}, your {{custom.vehicle|vehicle}} is due for service. 🚗\nBook a slot this week and get a free wash. Reply *SERVICE*.",
                "नमस्ते {{first_name|जी}}, आपकी {{custom.vehicle|गाड़ी}} की सर्विस का समय हो गया है। 🚗\nइस हफ़्ते स्लॉट बुक करें, धुलाई फ्री। *SERVICE* लिखें।",
                "Hi {{first_name|ji}}, aapki {{custom.vehicle|gaadi}} ki service due hai. 🚗\nIs hafte slot book karein, free wash milega. *SERVICE* likhiye.",
            ]],
            ['auto-testdrive', 'auto', 'offer', 'Test drive invite', 'video', 'video', [
                "🚙 Meet the new {{custom.model|(model)}}! Book a free test drive at home.\nFestive offers up to ₹{{custom.offer|50,000}}. Reply *DRIVE*.",
                "🚙 नई {{custom.model|(मॉडल)}} से मिलिए! घर पर फ्री टेस्ट ड्राइव बुक करें।\n₹{{custom.offer|50,000}} तक के त्योहारी ऑफ़र। *DRIVE* लिखें।",
                "🚙 Nayi {{custom.model|(model)}} se miliye! Ghar par free test drive book karein.\n₹{{custom.offer|50,000}} tak ke festive offers. *DRIVE* likhiye.",
            ]],
            ['auto-ready', 'auto', 'order_update', 'Vehicle ready for pickup', 'text', null, [
                "Hi {{first_name|there}}, your {{custom.vehicle|vehicle}} is ready for pickup! ✅\nBill: ₹{{custom.amount|(amount)}}. Workshop open till {{custom.time|7 pm}}.",
                "नमस्ते {{first_name|जी}}, आपकी {{custom.vehicle|गाड़ी}} तैयार है! ✅\nबिल: ₹{{custom.amount|(राशि)}}। वर्कशॉप {{custom.time|शाम 7 बजे}} तक खुली है।",
                "Hi {{first_name|ji}}, aapki {{custom.vehicle|gaadi}} ready hai! ✅\nBill: ₹{{custom.amount|(amount)}}. Workshop {{custom.time|7 pm}} tak khula hai.",
            ]],
            // Finance & insurance
            ['finance-premium', 'finance', 'payment', 'Premium / EMI due', 'text', null, [
                "Dear {{first_name|customer}}, your {{custom.product|premium}} of ₹{{custom.amount|(amount)}} is due on {{custom.due_date|(date)}}.\nPay securely: {{custom.link|(payment link)}}",
                "प्रिय {{first_name|ग्राहक}}, आपका ₹{{custom.amount|(राशि)}} का {{custom.product|प्रीमियम}} {{custom.due_date|(तारीख़)}} को देय है।\nसुरक्षित भुगतान: {{custom.link|(पेमेंट लिंक)}}",
                "Dear {{first_name|customer}}, aapka ₹{{custom.amount|(amount)}} ka {{custom.product|premium}} {{custom.due_date|(date)}} ko due hai.\nSecure payment: {{custom.link|(payment link)}}",
            ]],
            ['finance-welcome', 'finance', 'welcome', 'Policy / loan enquiry', 'text', null, [
                "Hello {{first_name|there}}, thank you for reaching out. 💼\nReply *1* for insurance, *2* for loans, *3* for investments. An advisor will call you back.",
                "नमस्ते {{first_name|जी}}, संपर्क करने के लिए धन्यवाद। 💼\nबीमा के लिए *1*, लोन के लिए *2*, निवेश के लिए *3* लिखें। सलाहकार आपको कॉल करेंगे।",
                "Hello {{first_name|ji}}, contact karne ke liye thanks. 💼\nInsurance ke liye *1*, loan ke liye *2*, investment ke liye *3* likhiye. Advisor aapko call karenge.",
            ]],
            ['finance-docs', 'finance', 'follow_up', 'Documents pending', 'text', null, [
                "Hi {{first_name|there}}, to process your application we still need: {{custom.documents|PAN, address proof}}.\nYou can send clear photos right here. 📄",
                "नमस्ते {{first_name|जी}}, आपका आवेदन आगे बढ़ाने के लिए अभी चाहिए: {{custom.documents|PAN, पते का प्रमाण}}।\nसाफ़ फ़ोटो यहीं भेज सकते हैं। 📄",
                "Hi {{first_name|ji}}, aapki application process karne ke liye abhi chahiye: {{custom.documents|PAN, address proof}}.\nClear photos yahin bhej sakte hain. 📄",
            ]],
            // Hotels
            ['hotel-booking', 'hotel', 'order_update', 'Booking confirmation', 'text', null, [
                "🏨 Booking confirmed, {{first_name|there}}! {{custom.room|Deluxe room}}, check-in {{custom.checkin|(date)}}, check-out {{custom.checkout|(date)}}.\nReply here for early check-in or airport pickup.",
                "🏨 बुकिंग पक्की, {{first_name|जी}}! {{custom.room|डीलक्स रूम}}, चेक-इन {{custom.checkin|(तारीख़)}}, चेक-आउट {{custom.checkout|(तारीख़)}}।\nजल्दी चेक-इन या एयरपोर्ट पिकअप के लिए यहीं लिखें।",
                "🏨 Booking confirm, {{first_name|ji}}! {{custom.room|Deluxe room}}, check-in {{custom.checkin|(date)}}, check-out {{custom.checkout|(date)}}.\nEarly check-in ya airport pickup ke liye yahin likhiye.",
            ]],
            ['hotel-offer', 'hotel', 'offer', 'Weekend getaway', 'image', 'image', [
                "🌄 *Weekend getaway:* stay 2 nights, get the 3rd free at {{custom.hotel|our resort}}.\nIncludes breakfast. Reply *STAY* for availability.",
                "🌄 *वीकेंड गेटअवे:* {{custom.hotel|हमारे रिसॉर्ट}} में 2 रात रुकें, तीसरी रात फ्री।\nनाश्ता शामिल। उपलब्धता के लिए *STAY* लिखें।",
                "🌄 *Weekend getaway:* {{custom.hotel|hamare resort}} mein 2 raat rukiye, teesri raat free.\nBreakfast included. Availability ke liye *STAY* likhiye.",
            ]],
            ['hotel-checkin', 'hotel', 'welcome', 'Pre-arrival welcome', 'text', null, [
                "Hi {{first_name|there}}, we look forward to welcoming you tomorrow! 🙏\nCheck-in from {{custom.time|12 noon}}. Directions: {{custom.map|(map link)}}",
                "नमस्ते {{first_name|जी}}, कल आपके स्वागत का इंतज़ार है! 🙏\nचेक-इन {{custom.time|दोपहर 12 बजे}} से। रास्ता: {{custom.map|(मैप लिंक)}}",
                "Hi {{first_name|ji}}, kal aapke swagat ka intezaar hai! 🙏\nCheck-in {{custom.time|12 noon}} se. Directions: {{custom.map|(map link)}}",
            ]],
            // Jewellery
            ['jewellery-collection', 'jewellery', 'offer', 'New collection', 'image', 'image', [
                "💍 Our new {{custom.collection|bridal collection}} has arrived!\n{{custom.offer|0% making charges}} this week only. Reply *VIEW* to see more designs.",
                "💍 नया {{custom.collection|ब्राइडल कलेक्शन}} आ गया है!\nसिर्फ़ इस हफ़्ते {{custom.offer|0% मेकिंग चार्ज}}। और डिज़ाइन देखने के लिए *VIEW* लिखें।",
                "💍 Naya {{custom.collection|bridal collection}} aa gaya hai!\nSirf is hafte {{custom.offer|0% making charges}}. Aur designs dekhne ke liye *VIEW* likhiye.",
            ]],
            ['jewellery-goldrate', 'jewellery', 'announcement', "Today's gold rate", 'text', null, [
                "📈 *Today's gold rate* ({{date}})\n22K: ₹{{custom.rate_22k|(rate)}}/g · 24K: ₹{{custom.rate_24k|(rate)}}/g\nVisit us or reply *BOOK* to lock today's rate.",
                "📈 *आज का सोने का भाव* ({{date}})\n22K: ₹{{custom.rate_22k|(भाव)}}/ग्राम · 24K: ₹{{custom.rate_24k|(भाव)}}/ग्राम\nआज का भाव लॉक करने के लिए *BOOK* लिखें।",
                "📈 *Aaj ka gold rate* ({{date}})\n22K: ₹{{custom.rate_22k|(rate)}}/g · 24K: ₹{{custom.rate_24k|(rate)}}/g\nAaj ka rate lock karne ke liye *BOOK* likhiye.",
            ]],
            ['jewellery-scheme', 'jewellery', 'payment', 'Gold scheme instalment', 'text', null, [
                "Hi {{first_name|there}}, your gold scheme instalment of ₹{{custom.amount|(amount)}} is due on {{custom.due_date|(date)}}. 🪙\nPay at the store or online: {{custom.link|(link)}}",
                "नमस्ते {{first_name|जी}}, आपकी गोल्ड स्कीम की ₹{{custom.amount|(राशि)}} की किस्त {{custom.due_date|(तारीख़)}} को है। 🪙\nस्टोर पर या ऑनलाइन भरें: {{custom.link|(लिंक)}}",
                "Hi {{first_name|ji}}, aapki gold scheme ki ₹{{custom.amount|(amount)}} ki kist {{custom.due_date|(date)}} ko due hai. 🪙\nStore par ya online bhariye: {{custom.link|(link)}}",
            ]],
            // Pharmacy
            ['pharmacy-refill', 'pharmacy', 'reminder', 'Medicine refill reminder', 'text', null, [
                "Hi {{first_name|there}}, your medicines may be running low. 💊\nReply *REFILL* and we'll deliver your usual order today.",
                "नमस्ते {{first_name|जी}}, आपकी दवाइयाँ ख़त्म होने वाली होंगी। 💊\n*REFILL* लिखें, हम आज ही आपका रोज़ का ऑर्डर पहुँचा देंगे।",
                "Hi {{first_name|ji}}, aapki dawaiyan khatam hone wali hongi. 💊\n*REFILL* likhiye, hum aaj hi aapka regular order deliver kar denge.",
            ]],
            ['pharmacy-order', 'pharmacy', 'order_update', 'Prescription order received', 'text', null, [
                "✅ Got your prescription, {{first_name|there}}! Total: ₹{{custom.amount|(amount)}}.\nDelivery by {{custom.time|6 pm}} today. Reply *OK* to confirm.",
                "✅ आपका पर्चा मिल गया, {{first_name|जी}}! कुल: ₹{{custom.amount|(राशि)}}।\nआज {{custom.time|शाम 6 बजे}} तक डिलीवरी। पक्का करने के लिए *OK* लिखें।",
                "✅ Aapka prescription mil gaya, {{first_name|ji}}! Total: ₹{{custom.amount|(amount)}}.\nAaj {{custom.time|6 pm}} tak delivery. Confirm karne ke liye *OK* likhiye.",
            ]],
            ['pharmacy-welcome', 'pharmacy', 'welcome', 'Order medicines on WhatsApp', 'text', null, [
                "Hi {{first_name|there}}! 💊 Send a photo of your prescription and we'll deliver to your door.\nFree delivery above ₹{{custom.min_order|500}}.",
                "नमस्ते {{first_name|जी}}! 💊 पर्चे की फ़ोटो भेजिए, हम दवाई घर पहुँचाएँगे।\n₹{{custom.min_order|500}} से ऊपर डिलीवरी फ्री।",
                "Hi {{first_name|ji}}! 💊 Prescription ki photo bhejiye, hum dawai ghar pahuncha denge.\n₹{{custom.min_order|500}} se upar free delivery.",
            ]],
            // Home services
            ['services-booking', 'services', 'appointment', 'Technician visit confirmed', 'text', null, [
                "✅ Booking confirmed! Our technician {{custom.technician|(name)}} will visit on {{custom.date|(date)}} between {{custom.slot|10 am–1 pm}}.\nReply *CHANGE* to reschedule.",
                "✅ बुकिंग पक्की! हमारे टेक्नीशियन {{custom.technician|(नाम)}} {{custom.date|(तारीख़)}} को {{custom.slot|सुबह 10–1 बजे}} के बीच आएँगे।\nसमय बदलने के लिए *CHANGE* लिखें।",
                "✅ Booking confirm! Hamare technician {{custom.technician|(name)}} {{custom.date|(date)}} ko {{custom.slot|10 am–1 pm}} ke beech aayenge.\nReschedule ke liye *CHANGE* likhiye.",
            ]],
            ['services-amc', 'services', 'offer', 'AMC / seasonal offer', 'image', 'image', [
                "❄️ *AC service offer:* full service + gas check at ₹{{custom.price|499}}.\nBook before summer rush! Reply *BOOK*.",
                "❄️ *AC सर्विस ऑफ़र:* पूरी सर्विस + गैस चेक सिर्फ़ ₹{{custom.price|499}} में।\nगर्मी से पहले बुक करें! *BOOK* लिखें।",
                "❄️ *AC service offer:* full service + gas check sirf ₹{{custom.price|499}} mein.\nGarmi se pehle book karein! *BOOK* likhiye.",
            ]],
            ['services-menu', 'services', 'menu', 'Services menu', 'text', null, [
                "🛠️ *How can we help?* (reply with a number)\n1. AC repair & service\n2. Plumbing\n3. Electrical\n4. Cleaning\n5. Talk to us",
                "🛠️ *हम कैसे मदद करें?* (नंबर लिखें)\n1. AC रिपेयर और सर्विस\n2. प्लंबिंग\n3. बिजली का काम\n4. सफ़ाई\n5. हमसे बात करें",
                "🛠️ *Hum kaise help karein?* (number likhiye)\n1. AC repair aur service\n2. Plumbing\n3. Electrical\n4. Cleaning\n5. Humse baat karein",
            ]],
            // Events & weddings
            ['events-invite', 'events', 'announcement', 'Event invitation', 'image', 'image', [
                "🎉 You're invited, {{first_name|there}}! {{custom.event|(event name)}} on {{custom.date|(date)}} at {{custom.venue|(venue)}}.\nReply *YES* to confirm your seat.",
                "🎉 आप आमंत्रित हैं, {{first_name|जी}}! {{custom.date|(तारीख़)}} को {{custom.venue|(स्थान)}} पर {{custom.event|(कार्यक्रम)}}।\nसीट पक्की करने के लिए *YES* लिखें।",
                "🎉 Aap invited hain, {{first_name|ji}}! {{custom.date|(date)}} ko {{custom.venue|(venue)}} par {{custom.event|(event name)}}.\nSeat confirm karne ke liye *YES* likhiye.",
            ]],
            ['events-reminder', 'events', 'reminder', 'Event day reminder', 'text', null, [
                "⏰ See you today, {{first_name|there}}! {{custom.event|The event}} starts at {{custom.time|(time)}}.\nVenue: {{custom.map|(map link)}}. Show this message at the entry.",
                "⏰ आज मिलते हैं, {{first_name|जी}}! {{custom.event|कार्यक्रम}} {{custom.time|(समय)}} पर शुरू होगा।\nस्थान: {{custom.map|(मैप लिंक)}}। एंट्री पर यह मैसेज दिखाएँ।",
                "⏰ Aaj milte hain, {{first_name|ji}}! {{custom.event|Event}} {{custom.time|(time)}} par shuru hoga.\nVenue: {{custom.map|(map link)}}. Entry par yeh message dikhaiye.",
            ]],
            ['events-thanks', 'events', 'follow_up', 'Thanks for attending', 'text', null, [
                "Thank you for joining us, {{first_name|there}}! 🙏\nPhotos and highlights: {{custom.link|(link)}}. Tell us how we did, reply 1–5.",
                "आने के लिए धन्यवाद, {{first_name|जी}}! 🙏\nफ़ोटो और झलकियाँ: {{custom.link|(लिंक)}}। हमें 1–5 में रेटिंग दें।",
                "Aane ke liye thanks, {{first_name|ji}}! 🙏\nPhotos aur highlights: {{custom.link|(link)}}. Humein 1–5 mein rating dijiye.",
            ]],
            // All businesses
            ['all-thanks', 'all', 'follow_up', 'Thank you for your purchase', 'text', null, [
                "Thank you for choosing us, {{first_name|there}}! 🙏\nIf you need anything, just reply here. We're happy to help.",
                "हमें चुनने के लिए धन्यवाद, {{first_name|जी}}! 🙏\nकुछ भी चाहिए तो यहीं जवाब दें। हम मदद के लिए हाज़िर हैं।",
                "Humein chunne ke liye thanks, {{first_name|ji}}! 🙏\nKuch bhi chahiye to yahin reply karein. Hum help ke liye ready hain.",
            ]],
            ['all-payment-received', 'all', 'payment', 'Payment received', 'text', null, [
                "✅ Payment of ₹{{custom.amount|(amount)}} received. Thank you, {{first_name|there}}!\nReceipt: {{custom.link|(receipt link)}}",
                "✅ ₹{{custom.amount|(राशि)}} का भुगतान मिल गया। धन्यवाद, {{first_name|जी}}!\nरसीद: {{custom.link|(रसीद लिंक)}}",
                "✅ ₹{{custom.amount|(amount)}} ka payment mil gaya. Thank you, {{first_name|ji}}!\nReceipt: {{custom.link|(receipt link)}}",
            ]],
            ['all-away', 'all', 'welcome', 'After-hours reply', 'text', null, [
                "Thanks for your message! 🌙 We're closed right now and will reply by {{custom.open_time|10 am}} tomorrow.",
                "मैसेज के लिए धन्यवाद! 🌙 अभी हम बंद हैं, कल {{custom.open_time|सुबह 10 बजे}} तक जवाब देंगे।",
                "Message ke liye thanks! 🌙 Abhi hum band hain, kal {{custom.open_time|10 am}} tak reply karenge.",
            ]],
            // Festivals
            ['festival-diwali', 'all', 'festival', 'Diwali wishes + offer', 'image', 'image', [
                "🪔 Happy Diwali, {{first_name|there}}! May this festival of lights bring joy and prosperity to your family.\nOur Diwali offer: {{custom.offer|special discounts}} till {{custom.end_date|Bhai Dooj}}.",
                "🪔 दीपावली की हार्दिक शुभकामनाएँ, {{first_name|जी}}! यह रोशनी का पर्व आपके परिवार में सुख-समृद्धि लाए।\nदिवाली ऑफ़र: {{custom.end_date|भाई दूज}} तक {{custom.offer|ख़ास छूट}}।",
                "🪔 Happy Diwali, {{first_name|ji}}! Yeh roshni ka tyohaar aapke parivaar mein khushiyan aur samriddhi laaye.\nDiwali offer: {{custom.end_date|Bhai Dooj}} tak {{custom.offer|special discounts}}.",
            ]],
            ['festival-holi', 'all', 'festival', 'Holi wishes', 'image', 'image', [
                "🎨 Happy Holi, {{first_name|there}}! Wishing you a colourful and joyful festival. Stay safe and enjoy!",
                "🎨 होली की शुभकामनाएँ, {{first_name|जी}}! आपका त्योहार रंगों और खुशियों से भरा हो।",
                "🎨 Happy Holi, {{first_name|ji}}! Aapka tyohaar rangon aur khushiyon se bhara ho. Safe rahiye, enjoy kariye!",
            ]],
            ['festival-eid', 'all', 'festival', 'Eid Mubarak', 'image', 'image', [
                "🌙 Eid Mubarak, {{first_name|there}}! May this Eid bring peace, happiness and blessings to you and your loved ones.",
                "🌙 ईद मुबारक, {{first_name|जी}}! यह ईद आपके और आपके अपनों के लिए अमन, खुशियाँ और बरकत लाए।",
                "🌙 Eid Mubarak, {{first_name|ji}}! Yeh Eid aapke aur aapke apno ke liye aman, khushiyan aur barkat laaye.",
            ]],
            ['festival-christmas', 'all', 'festival', 'Merry Christmas', 'image', 'image', [
                "🎄 Merry Christmas, {{first_name|there}}! Wishing you warmth, joy and lots of cake this season.",
                "🎄 क्रिसमस की शुभकामनाएँ, {{first_name|जी}}! यह त्योहार आपके जीवन में खुशियाँ और प्यार लाए।",
                "🎄 Merry Christmas, {{first_name|ji}}! Is season mein aapko dher saari khushiyan aur cake mile.",
            ]],
            ['festival-newyear', 'all', 'festival', 'New Year wishes', 'image', 'image', [
                "🎆 Happy New Year, {{first_name|there}}! Thank you for being with us. Here's to a great {{custom.year|year}} together.",
                "🎆 नए साल की शुभकामनाएँ, {{first_name|जी}}! साथ बने रहने के लिए धन्यवाद। आने वाला साल शानदार हो।",
                "🎆 Happy New Year, {{first_name|ji}}! Saath rehne ke liye thanks. Aane wala saal shandaar ho.",
            ]],
            ['festival-rakhi', 'all', 'festival', 'Raksha Bandhan', 'image', 'image', [
                "🧵 Happy Raksha Bandhan, {{first_name|there}}! Celebrate the bond with a special gift. Rakhi offers till {{custom.end_date|Monday}}.",
                "🧵 रक्षाबंधन की शुभकामनाएँ, {{first_name|जी}}! इस रिश्ते का जश्न ख़ास तोहफ़े से मनाएँ। राखी ऑफ़र {{custom.end_date|सोमवार}} तक।",
                "🧵 Happy Raksha Bandhan, {{first_name|ji}}! Is rishte ko special gift se celebrate kariye. Rakhi offers {{custom.end_date|Monday}} tak.",
            ]],
            ['festival-navratri', 'all', 'festival', 'Navratri & Dussehra', 'image', 'image', [
                "🙏 Happy Navratri, {{first_name|there}}! May Maa Durga bless you with strength and success. Shubh Dussehra in advance!",
                "🙏 नवरात्रि की शुभकामनाएँ, {{first_name|जी}}! माँ दुर्गा आपको शक्ति और सफलता दें। दशहरे की अग्रिम बधाई!",
                "🙏 Happy Navratri, {{first_name|ji}}! Maa Durga aapko shakti aur safalta dein. Dussehra ki advance badhai!",
            ]],
            ['festival-independence', 'all', 'festival', 'Independence Day', 'image', 'image', [
                "🇮🇳 Happy Independence Day, {{first_name|there}}! Proud to serve you. Freedom sale: {{custom.offer|special prices}} today only.",
                "🇮🇳 स्वतंत्रता दिवस की शुभकामनाएँ, {{first_name|जी}}! आपकी सेवा पर गर्व है। फ्रीडम सेल: सिर्फ़ आज {{custom.offer|ख़ास दाम}}।",
                "🇮🇳 Happy Independence Day, {{first_name|ji}}! Aapki seva par garv hai. Freedom sale: sirf aaj {{custom.offer|special prices}}.",
            ]],
            ['festival-ganesh', 'all', 'festival', 'Ganesh Chaturthi', 'image', 'image', [
                "🐘 Happy Ganesh Chaturthi, {{first_name|there}}! May Bappa remove every obstacle from your path. Ganpati Bappa Morya!",
                "🐘 गणेश चतुर्थी की शुभकामनाएँ, {{first_name|जी}}! बप्पा आपके सारे विघ्न दूर करें। गणपति बप्पा मोरया!",
                "🐘 Happy Ganesh Chaturthi, {{first_name|ji}}! Bappa aapke saare vighn door karein. Ganpati Bappa Morya!",
            ]],
            ['festival-sankranti', 'all', 'festival', 'Makar Sankranti / Pongal', 'image', 'image', [
                "🪁 Happy Makar Sankranti & Pongal, {{first_name|there}}! Wishing you a sweet harvest season and high-flying success.",
                "🪁 मकर संक्रांति और पोंगल की शुभकामनाएँ, {{first_name|जी}}! तिल-गुड़ सी मिठास और ऊँची उड़ान वाली सफलता मिले।",
                "🪁 Happy Makar Sankranti aur Pongal, {{first_name|ji}}! Til-gud jaisi mithaas aur oonchi udaan wali safalta mile.",
            ]],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: array<string, array{0: string, 1: list<string>}>}> */
    private static function polls(): array
    {
        return [
            ['all-feedback-poll', 'all', 'feedback', 'Feedback poll (1–5)', [
                'en' => ['How was your experience with us?', ['😍 Excellent', '🙂 Good', '😐 Okay', '🙁 Poor']],
                'hi' => ['हमारे साथ आपका अनुभव कैसा रहा?', ['😍 बहुत बढ़िया', '🙂 अच्छा', '😐 ठीक-ठाक', '🙁 ख़राब']],
                'hinglish' => ['Hamare saath aapka experience kaisa raha?', ['😍 Bahut badhiya', '🙂 Accha', '😐 Theek-thaak', '🙁 Kharab']],
            ]],
            ['clinic-slot-poll', 'clinic', 'appointment', 'Pick an appointment slot', [
                'en' => ['Which time suits you for the appointment?', ['Morning (10–12)', 'Afternoon (2–5)', 'Evening (6–8)']],
                'hi' => ['अपॉइंटमेंट के लिए कौन-सा समय ठीक रहेगा?', ['सुबह (10–12)', 'दोपहर (2–5)', 'शाम (6–8)']],
                'hinglish' => ['Appointment ke liye kaunsa time theek rahega?', ['Morning (10–12)', 'Afternoon (2–5)', 'Evening (6–8)']],
            ]],
            ['restaurant-poll', 'restaurant', 'menu', 'What should we cook this weekend?', [
                'en' => ["Vote for this weekend's special! 🍲", ['Biryani', 'Chole Bhature', 'Pizza', 'South Indian thali']],
                'hi' => ['इस वीकेंड का स्पेशल आप चुनिए! 🍲', ['बिरयानी', 'छोले भटूरे', 'पिज़्ज़ा', 'साउथ इंडियन थाली']],
                'hinglish' => ['Is weekend ka special aap chuniye! 🍲', ['Biryani', 'Chole Bhature', 'Pizza', 'South Indian thali']],
            ]],
            ['education-course-poll', 'education', 'welcome', 'Which course interests you?', [
                'en' => ['Which course are you interested in?', ['Class 10 board prep', 'Class 12 / JEE', 'NEET', 'Spoken English']],
                'hi' => ['आपकी रुचि किस कोर्स में है?', ['कक्षा 10 बोर्ड तैयारी', 'कक्षा 12 / JEE', 'NEET', 'स्पोकन इंग्लिश']],
                'hinglish' => ['Aapka interest kis course mein hai?', ['Class 10 board prep', 'Class 12 / JEE', 'NEET', 'Spoken English']],
            ]],
            ['events-rsvp-poll', 'events', 'announcement', 'RSVP poll', [
                'en' => ['Will you join us at the event?', ['Yes, I will come 🎉', 'Maybe', "Sorry, can't make it"]],
                'hi' => ['क्या आप कार्यक्रम में आएँगे?', ['हाँ, ज़रूर आऊँगा 🎉', 'शायद', 'माफ़ कीजिए, नहीं आ पाऊँगा']],
                'hinglish' => ['Kya aap event mein aayenge?', ['Haan, zaroor aaunga 🎉', 'Shayad', 'Sorry, nahi aa paunga']],
            ]],
            ['fitness-class-poll', 'fitness', 'menu', 'Pick your class', [
                'en' => ['Which class would you like to try?', ['Zumba', 'Yoga', 'Strength training', 'CrossFit']],
                'hi' => ['आप कौन-सी क्लास आज़माना चाहेंगे?', ['ज़ुम्बा', 'योग', 'स्ट्रेंथ ट्रेनिंग', 'क्रॉसफ़िट']],
                'hinglish' => ['Aap kaunsi class try karna chahenge?', ['Zumba', 'Yoga', 'Strength training', 'CrossFit']],
            ]],
            ['travel-destination-poll', 'travel', 'offer', 'Where to next?', [
                'en' => ['Where should our next group trip go? ✈️', ['Goa', 'Manali', 'Kerala', 'Rajasthan']],
                'hi' => ['हमारा अगला ग्रुप टूर कहाँ जाए? ✈️', ['गोवा', 'मनाली', 'केरल', 'राजस्थान']],
                'hinglish' => ['Hamara next group trip kahan jaaye? ✈️', ['Goa', 'Manali', 'Kerala', 'Rajasthan']],
            ]],
            ['retail-preference-poll', 'retail', 'offer', 'What would you like to see?', [
                'en' => ['What should we add to the store next?', ['Ethnic wear', 'Western wear', 'Footwear', 'Accessories']],
                'hi' => ['स्टोर में आगे क्या जोड़ें?', ['एथनिक वियर', 'वेस्टर्न वियर', 'फ़ुटवियर', 'एक्सेसरीज़']],
                'hinglish' => ['Store mein aage kya add karein?', ['Ethnic wear', 'Western wear', 'Footwear', 'Accessories']],
            ]],
            ['salon-service-poll', 'salon', 'appointment', 'Which service today?', [
                'en' => ['Which service would you like to book?', ['Haircut', 'Facial', 'Hair spa', 'Manicure & pedicure']],
                'hi' => ['आप कौन-सी सेवा बुक करना चाहेंगे?', ['हेयरकट', 'फेशियल', 'हेयर स्पा', 'मैनीक्योर और पेडीक्योर']],
                'hinglish' => ['Aap kaunsi service book karna chahenge?', ['Haircut', 'Facial', 'Hair spa', 'Manicure aur pedicure']],
            ]],
            ['realestate-budget-poll', 'realestate', 'follow_up', 'Budget poll', [
                'en' => ['What is your budget?', ['Under ₹40 lakh', '₹40–70 lakh', '₹70 lakh–1 crore', 'Above ₹1 crore']],
                'hi' => ['आपका बजट कितना है?', ['₹40 लाख से कम', '₹40–70 लाख', '₹70 लाख–1 करोड़', '₹1 करोड़ से ज़्यादा']],
                'hinglish' => ['Aapka budget kitna hai?', ['₹40 lakh se kam', '₹40–70 lakh', '₹70 lakh–1 crore', '₹1 crore se upar']],
            ]],
        ];
    }
}
