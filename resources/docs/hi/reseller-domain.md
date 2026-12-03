---
title: अपना डोमेन इस्तेमाल करें
summary: ऐप को अपने वेब पते पर चलाएँ, जैसे app.yourcompany.com, मुफ़्त SSL ताले के साथ।
keywords: custom domain, अपना डोमेन, डोमेन, dns, cname, txt record, a record, ssl, https, godaddy, hostinger, subdomain, सबडोमेन, domain verify
---

## यह क्या करता है

आपके ग्राहक ऐप को platform के पते की जगह आपके अपने वेब पते पर खोल सकते हैं, जैसे `app.sharmaconnect.in`।
आप उस कंपनी में दो **DNS records** जोड़ते हैं जहाँ से डोमेन खरीदा था। :app उन्हें जाँचता है और आपके लिए **SSL certificate** (ताला और `https://`) सेट कर देता है।

उदाहरण: Sharma Digital `app.sharmaconnect.in` जोड़ती है। एक घंटे बाद उनके ग्राहक वहाँ login करते हैं और Sharma Connect ब्रांड देखते हैं।

## शुरू करने से पहले

- आपका अपना डोमेन, जैसे `sharmaconnect.in`, और उसके **registrar** (जिस कंपनी से खरीदा, जैसे GoDaddy या Hostinger) का login।
- आपकी branding सेट हो: [अपना ब्रांड नाम, logo और रंग सेट करें](/docs/reseller-branding)।

### दो शब्द समझ लें

- **DNS** इंटरनेट की पता-किताब है। यह browser को बताती है कि कोई वेब पता कहाँ है। **DNS record** उस किताब की एक लाइन है।
- **Subdomain** आपके डोमेन के आगे लगा नाम है, जैसे `app.sharmaconnect.in` में `app`। ऐप के लिए subdomain इस्तेमाल करें, ताकि आपकी मुख्य वेबसाइट चलती रहे।

## स्टेप्स

### 1. :app में डोमेन जोड़ें

1. रीसेलर पैनल के मेनू में **Domains** पर क्लिक करें।
2. **Add a domain** में पूरा पता लिखें, जैसे `app.sharmaconnect.in`।
3. **Add domain** पर क्लिक करें।

   ![Domains पेज: Add a domain बॉक्स और Add domain बटन हाइलाइट किया हुआ](/docs-img/reseller/domains-add.webp)

4. आपके डोमेन का एक कार्ड दिखेगा, **Pending** badges के साथ, और **Add these DNS records at your domain provider:** के नीचे दो records:

   ![Pending डोमेन कार्ड: CNAME और TXT records और उनके copy बटन](/docs-img/reseller/domain-dns-records.webp)

### 2. दोनों records समझें

| Type | क्या करता है | Name (host) | Value |
|---|---|---|---|
| **CNAME** | आपके पते पर आने वालों को ऐप के servers पर भेजता है | आपका डोमेन, जैसे `app.sharmaconnect.in` | कार्ड पर दिखा target |
| **TXT** | साबित करता है कि डोमेन आपका है (एक secret नोट, जो सिर्फ़ मालिक लिख सकता है) | `_domain-verify.` + आपका डोमेन | कार्ड पर दिखा लंबा code |

हर value के पास copy बटन है। उसी से कॉपी करें, ताकि कुछ गलत न लिखा जाए।

### 3. Registrar पर records जोड़ें

हर registrar थोड़ा अलग दिखता है, पर स्टेप्स एक जैसे हैं। (GoDaddy: **My Products → DNS**। Hostinger: **Domains → DNS / Nameservers**।)

1. Registrar पर sign in करें और अपने डोमेन का **DNS** या **Manage DNS** पेज खोलें।
2. **Add record** (या **Add new record**) पर क्लिक करें।
3. पहले record के लिए **Type**: `CNAME` चुनें।
4. **Name** (या **Host**) में सिर्फ़ डोमेन से पहले वाला हिस्सा लिखें: `app`।
5. **Value** (या **Points to** / **Target**) में :app से CNAME target पेस्ट करें।
6. **TTL** (record कितनी देर याद रहे) default रहने दें, या 1 hour चुनें। सेव करें।
7. फिर से **Add record** पर क्लिक करें। **Type**: `TXT` चुनें।
8. **Name** में `_domain-verify.app` लिखें (:app वाला TXT name, बिना `.sharmaconnect.in` के)।
9. **Value** में :app से लंबा code पेस्ट करें। सेव करें।

> [!TIP]
> ज़्यादातर registrar नाम के बाद आपका डोमेन खुद जोड़ देते हैं। वहाँ पूरा `app.sharmaconnect.in` लिखा, तो यह `app.sharmaconnect.in.sharmaconnect.in` बन सकता है। सिर्फ़ छोटा हिस्सा लिखें।

### 4. जाँच का इंतज़ार करें

1. :app हर 10 मिनट में आपके records अपने-आप जाँचता है। DNS बदलाव में एक घंटे तक लग सकता है।
2. तुरंत जाँचने के लिए डोमेन कार्ड पर **Check now** पर क्लिक करें।
3. दोनों records मिलते ही डोमेन पर **Verified** और SSL पर **Issuing** दिखेगा। अब :app आपके लिए SSL certificate बनाता है। आपको कुछ खरीदना या upload नहीं करना।
4. SSL पर **Active** दिखते ही कार्ड पर **Live at https://…** लिखा आएगा। आपका डोमेन तैयार है।

## जाँचें कि काम हुआ

- कार्ड पर **Verified** और **SSL: Active** दिखता है।
- Browser में `https://app.sharmaconnect.in` खोलें। आपके ब्रांड वाला login पेज और ताला दिखेगा।

## टिप्स और आम गलतियाँ

- **"TXT record … not found or has a different value."** TXT का name या value गलत है, या अभी live नहीं हुआ। Extra space और ऊपर वाली छोटे नाम की टिप जाँचें।
- **"… must point to … (CNAME) or its IP address (A record)."** CNAME नहीं है या कहीं और जा रहा है। उसी नाम का कोई पुराना A या CNAME record पहले हटाएँ।
- `app.` के बिना मुख्य डोमेन (जैसे `sharmaconnect.in`) चाहिए? ज़्यादातर registrar वहाँ CNAME नहीं लगाने देते। तब platform के IP address वाला **A record** चाहिए। IP के लिए support से पूछें। Subdomain आसान है।
- Cloudflare इस्तेमाल करते हैं? Record को **DNS only** (grey cloud) रखें, proxied नहीं, वरना जाँच फ़ेल होगी।
- डोमेन जोड़ने के दो हफ़्ते तक अपने-आप जाँच होती है। उसके बाद **Check now** पर क्लिक करें।
- SSL पर **Failed** दिखे तो देखें कि records अब भी हैं, फिर support से संपर्क करें।
- डोमेन हटाने के लिए bin बटन पर क्लिक करके कन्फ़र्म करें। फिर ग्राहक उस पते का इस्तेमाल नहीं कर पाएँगे।

> [!NOTE]
> पेज के ऊपर एक नोट दिख सकता है कि अपने-आप verification और SSL अभी शुरू किए जा रहे हैं। आप अभी डोमेन और records जोड़ सकते हैं; verify होते ही यह live हो जाएगा। अगर नोट में कोई और पता दिखे, तो तब तक आपके ग्राहक उसे इस्तेमाल कर सकते हैं।

## आगे क्या

- [ग्राहक जोड़ें और संभालें](/docs/reseller-customers)
- [अपना ब्रांड नाम, logo और रंग सेट करें](/docs/reseller-branding)
