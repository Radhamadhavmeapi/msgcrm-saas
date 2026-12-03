---
title: ग्राहक जोड़ें और संभालें
summary: ग्राहक के लिए login और workspace बनाएँ, उनका प्लान और expiry सेट करें, और suspend या फिर से चालू करें।
keywords: reseller customers, ग्राहक, नया ग्राहक, add customer, client, क्लाइंट, workspace, suspend, बंद करें, reactivate, चालू करें, plan expiry, renew
---

## यह क्या करता है

आपके हर ग्राहक को एक **workspace** मिलता है: ऐप में उनकी अपनी प्राइवेट जगह, अपने नंबर, कॉन्टैक्ट और टीम के साथ।
**Customers** पेज से आप ग्राहक बनाते हैं, उन्हें प्लान देते हैं, और suspend या फिर से चालू करते हैं।

उदाहरण: Sharma Digital, Dr. Iyer के email के साथ "Iyer Clinic" जोड़ती है। Dr. Iyer को email मिलता है, वे password सेट करते हैं और "Sharma Connect" चलाना शुरू करते हैं।

## शुरू करने से पहले

- रीसेलर पैनल का access: [रीसेलर पैनल को जानें](/docs/reseller-overview)।
- ज़रूरी नहीं पर काम का: आपके अपने प्लान: [अपने प्लान बनाएँ](/docs/reseller-plans)।

## स्टेप्स

### ग्राहक जोड़ें

1. रीसेलर पैनल के मेनू में **Customers** पर क्लिक करें।
2. **Add customer** पर क्लिक करें।

   ![Customers पेज: ग्राहकों की लिस्ट और Add customer बटन हाइलाइट किया हुआ](/docs/img/reseller/customers.webp)

3. **Full name** में ग्राहक का नाम लिखें।
4. **Email address** में उनका email लिखें। वे इसी से login करेंगे।
5. चाहें तो **Phone (optional)** में country code के साथ फ़ोन लिखें, जैसे `+91 98XXX XX210`।
6. **Workspace name** में उनके बिज़नेस का नाम लिखें, जैसे `Iyer Clinic`।
7. **Password (optional)** खाली छोड़ें। तब :app ग्राहक को अपना password सेट करने का लिंक email कर देगा।

   ![Add customer फ़ॉर्म: Full name, Email address, Phone, Workspace name और Password](/docs/img/reseller/customer-create.webp)

8. **Create customer** पर क्लिक करें।

### ग्राहक को प्लान दें

1. लिस्ट में उस ग्राहक के **Plan** कॉलम के टेक्स्ट पर क्लिक करें (प्लान न हो तो **Default** लिखा होता है)।
2. **Plan for …** विंडो में अपना कोई प्लान चुनें, या **Default (no plan)**।
3. **Expires on** में तारीख चुनें। यह आज के बाद की होनी चाहिए। Expiry न रखनी हो तो खाली छोड़ें।

   ![Plan for विंडो: प्लान बॉक्स और Expires on तारीख](/docs/img/reseller/customer-plan-dialog.webp)

4. **Save** पर क्लिक करें।

### Suspend करें या फिर से चालू करें

1. ग्राहक की लाइन में **Suspend** पर क्लिक करें। उनका workspace तुरंत रुक जाता है: उन्हें "suspended" पेज दिखता है और उनकी API keys काम करना बंद कर देती हैं। उनका डेटा सुरक्षित रहता है।
2. वापस चालू करने के लिए उसी लाइन में **Reactivate** पर क्लिक करें।
3. कई ग्राहकों के लिए एक साथ: लाइनों के बाईं ओर के बॉक्स टिक करें, फिर लिस्ट के ऊपर **Suspend** या **Reactivate** पर क्लिक करें।

## जाँचें कि काम हुआ

- **Customer created. We emailed … a link to set their password.** मैसेज दिखेगा।
- ग्राहक लिस्ट में status **Active**, owner का email और प्लान के साथ दिखेगा।
- प्लान सेट करने के बाद **Plan** कॉलम में प्लान का नाम और **until** के साथ expiry तारीख दिखेगी।

## टिप्स और आम गलतियाँ

- **"The email has already been taken."** इस email का platform पर पहले से अकाउंट है। इस ग्राहक के लिए दूसरा email लें।
- ग्राहक का email भरोसेमंद माना जाता है क्योंकि आपने जोड़ा है, इसलिए उन्हें उसे verify नहीं करना पड़ता।
- अगर **Add customer** की जगह **Customer limit reached** दिखे, तो आपके सारे customer workspaces इस्तेमाल हो चुके हैं। Limit बढ़वाने के लिए support से संपर्क करें।
- Expiry तारीख के बाद ग्राहक को थोड़ा **Grace period** मिलता है, फिर **Sending paused** हो जाता है। उनका डेटा रहता है। भेजना फिर शुरू करने के लिए तारीख बढ़ाएँ, या उनका पेमेंट approve करें।
- ग्राहक जल्दी ढूँढने के लिए search बॉक्स (**Search by name or email**) और **All**, **Active**, **Suspended** chips इस्तेमाल करें।

## आगे क्या

- [ग्राहकों से पेमेंट लें](/docs/reseller-payments)
- [अपने प्लान बनाएँ](/docs/reseller-plans)
