---
title: Flow के हर स्टेप की जानकारी
summary: Chatbot flow के सभी 13 स्टेप क्या करते हैं, उनकी सेटिंग और एक छोटा उदाहरण।
keywords: flow steps, स्टेप, nodes, menu, question, सवाल, condition, शर्त, wait, delay, hand over, handoff, http request, webhook, ai reply, go to flow, end, variables
---

## यह क्या करता है

Chatbot flow **स्टेप** (बॉक्स) से बनता है। यह गाइड **Add a step** लिस्ट के हर स्टेप को समझाती है: वो क्या करता है, उसमें क्या भरना है, और एक उदाहरण।
उदाहरण: Patel Sweets का ऑर्डर बॉट **Ask a question** से ऑर्डर नंबर लेता है और **HTTP request** से उसे ढूँढता है।

## शुरू करने से पहले

- Builder में खुला एक flow। देखें [Chatbot flow बनाएँ](/docs/flow-builder)।
- **Variables** समझ लें: अपने-आप भरने वाली खाली जगह। `{{first_name}}` contact का पहला नाम है, `{{custom.city}}` एक custom field, और `{{var.answer}}` इसी flow में पहले सेव किया गया जवाब।

## स्टेप्स

1. Builder में बाईं ओर **Add a step** के नीचे किसी स्टेप पर क्लिक करें। बॉक्स कैनवास पर आ जाता है।

   ![Flow builder में Add a step लिस्ट, सारे स्टेप के साथ](/docs/img/automation/flow-add-step.webp)

2. बॉक्स पर क्लिक करके दाईं ओर उसकी सेटिंग खोलें।
3. **Start** को छोड़कर हर स्टेप में **Label (optional)** है: बॉक्स पर दिखने वाला छोटा नाम, जैसे "Ask city"।
4. बॉक्स के नीचे वाले बिंदुओं को अगले स्टेप से जोड़ें।

### Start

- **क्या करता है**: trigger मैच होने पर flow यहीं से शुरू होता है। हर flow में ठीक एक Start होता है, और इसे हटा नहीं सकते।
- **सेटिंग**: बॉक्स में कुछ नहीं। Trigger ऊपर **Settings** से सेट करें।
- **उदाहरण**: Start → **Menu** "How can we help?"

### Send message

- **क्या करता है**: एक मैसेज भेजता है, फिर सीधे अगले स्टेप पर जाता है।
- **सेटिंग**: **Message** (variables के साथ टेक्स्ट) या **…or send a template**।
- **उदाहरण**: "Thanks {{first_name}}! Our shop is open 9 AM to 8 PM. 🕘"

### Menu

- **क्या करता है**: एक सवाल और विकल्पों की नंबर वाली लिस्ट भेजता है और इंतज़ार करता है। ग्राहक नंबर या विकल्प का टेक्स्ट लिखकर जवाब देता है।
- **सेटिंग**: **Question**; **Options** (2 से 10; **Add option**); **Save the choice to** (contact field या flow variable)।
- **आउटपुट**: हर विकल्प का एक बिंदु, और **other**। एक गलत जवाब पर बॉट फिर पूछता है ("Please reply with a number from 1 to …")। दूसरे गलत जवाब पर **other** रास्ता लेता है।
- **उदाहरण**: "What would you like? 1. Price list 2. Delivery 3. Talk to a person"। **other** को **Hand over to team** से जोड़ें।

### Ask a question

- **क्या करता है**: सवाल पूछता है, जवाब का इंतज़ार करता है, जाँचता है और सेव करता है।
- **सेटिंग**: **Question**; **Expect**: **Any text**, **A number**, **An email**, **A phone number** या **A date**; **Save the answer to**: **Contact name**, **Contact email**, **Company**, कोई custom field (**Field: …**) या **Flow variable…**; **If the answer is not valid, say**।
- **गलत जवाब**: बॉट आपका "not valid" टेक्स्ट दोहराता है। तीसरे गलत जवाब के बाद वो कहता है कि टीम मेंबर मदद करेगा और चैट सौंप देता है।
- **उदाहरण**: "What is your email?", **An email** के साथ, **Contact email** में सेव, और गलती का टेक्स्ट "Please send an email like name@example.com"।

### Condition

- **क्या करता है**: कुछ जाँचता है और **yes** या **no** रास्ते पर जाता है।
- **सेटिंग**: **Match**: **All rules must match** या **Any rule matches**; एक या ज़्यादा rules (**Add rule**)। एक rule जाँचता है:
  - **Flow variable**: सेव किया जवाब, जैसे `answer`।
  - **Contact field**: `name`, `email`, `phone`, `stage` या `custom.city`।
  - **Tag**: **has tag** / **does not have**।
  - **Business hours**: **we are open** / **we are closed**। देखें [Business hours सेट करें](/docs/business-hours)।
  - **Time of day**: `18:00` जैसे समय से तुलना (भारत का समय)।
  - तुलना **=**, **≠**, **contains**, **>**, **<**, **is set** या **is empty** से।
- **उदाहरण**: अगर **Business hours** **we are closed** → yes: "We'll call you tomorrow" / no: **Hand over to team**।

### Update contact

- **क्या करता है**: contact को चुपचाप बदलता है, फिर आगे बढ़ता है।
- **सेटिंग**: **Add tags** (tags पर क्लिक); **Set stage** (या **Keep stage**); **Set a flow variable** (नाम और value)।
- **उदाहरण**: ग्राहक अपनी ज़रूरत बताए तो "Bot lead" tag लगाएँ और stage "Interested" करें।

### Wait

- **क्या करता है**: flow को रोकता है, फिर अपने-आप आगे बढ़ता है।
- **सेटिंग**: **Wait (minutes)**, कम से कम 1।
- **उदाहरण**: "Your order is booked ✅" → **Wait** 30 → "Anything else we can help with?"
- इंतज़ार के दौरान ग्राहक लिखे तो बॉट उस मैसेज का जवाब नहीं देता।

### Hand over to team

- **क्या करता है**: बॉट खत्म करता है और चैट Live Chat में आपकी टीम के लिए खोलता है। Flow कार्ड इसे **to team** में गिनता है।
- **सेटिंग**: **Message (optional)**; **Assign to** कोई टीम मेंबर या **Leave unassigned**।
- **उदाहरण**: "Connecting you to our team… 👩‍💼", Ramesh को assign।

### HTTP request

- **क्या करता है**: किसी दूसरे सिस्टम (जैसे आपका ऑर्डर सॉफ़्टवेयर) से जानकारी माँगता है। तकनीकी लोगों के लिए।
- **सेटिंग**: **Method** (GET, POST, PUT, PATCH, DELETE); **URL** (सिर्फ़ public http(s), variables चलते हैं); **Headers** (**Add header**); GET के अलावा **Body (JSON)**; **Save from the response** (`data.status` जैसा path, `{{var.status}}` में सेव, **Add mapping**)।
- **आउटपुट**: काम हुआ तो **ok**, नहीं तो **error**। Request ज़्यादा से ज़्यादा 8 सेकंड इंतज़ार करता है।
- **उदाहरण**: GET `https://yourshop.com/api/orders/{{var.order}}`, `status` सेव करें → "Order {{var.order}} is {{var.status}}"।

### Webhook out

- **क्या करता है**: flow के सेव किए जवाब किसी दूसरे सिस्टम को भेजता है, फिर आगे बढ़ता है। तकनीकी लोगों के लिए।
- **सेटिंग**: **URL** (सिर्फ़ public http(s))।
- **उदाहरण**: lead का नाम, ईमेल और ज़रूरत अपनी Google Sheet या Zapier hook पर भेजें। देखें [Integrations](/docs/integrations)।

### AI reply

- **क्या करता है**: AI को ग्राहक के आखिरी मैसेज का जवाब आपके knowledge base से देने देता है।
- **सेटिंग**: **Instructions for the AI**, जैसे "Answer questions about our sweets and delivery. Be brief and friendly."
- **आउटपुट**: AI ने जवाब दिया तो **replied**; AI उपलब्ध नहीं या पक्का नहीं तो **no AI**। AI को platform admin सेट करता है और यह आपके plan में होना चाहिए। देखें [AI से ग्राहकों को जवाब दिलाएँ](/docs/ai-replies)।
- **उदाहरण**: AI reply → **replied**: **Menu** "Anything else?" / **no AI**: **Hand over to team**।

### Go to flow

- **क्या करता है**: यह flow खत्म करके दूसरा लाइव flow शुरू करता है। सेव किए जवाब साथ जाते हैं।
- **सेटिंग**: **Continue in flow** (एक flow चुनें)।
- **उदाहरण**: "Main menu" flow विकल्प 2 को आपके "Order status" flow पर भेजता है।

### End

- **क्या करता है**: flow खत्म करता है। Flow कार्ड इसे **finished** में गिनता है।
- **सेटिंग**: **Message (optional)**।
- **उदाहरण**: "Thank you! Type *menu* to see the options again."

## जाँचें कि काम हुआ

- **Test** क्लिक करें, फिर **Start test**, और हर रास्ता आज़माएँ, गलत जवाब भी।
- **Publish** क्लिक करें। कोई स्टेप अधूरा हो तो "… needs a question and at least two options." जैसा नोट दिखता है।

## टिप्स और आम गलतियाँ

- हर बिंदु से सिर्फ़ एक तीर जा सकता है। उसी बिंदु से नया तीर खींचने पर पुराना हट जाता है।
- जिस स्टेप से कोई तीर बाहर नहीं जाता, flow वहीं खत्म होता है।
- Menu के विकल्प नंबर वाली टेक्स्ट लिस्ट में जाते हैं, WhatsApp बटन में नहीं।
- Test mode में contact "Test User" होता है, tags हमेशा "no", business hours हमेशा "open", HTTP और webhook स्टेप छोड़ दिए जाते हैं, और AI **no AI** रास्ता लेता है।
- सवाल से सेव होने वाले contact fields (नाम, ईमेल, custom fields) असली चैट में contact में लिखे जाते हैं, test mode में नहीं।

> [!WARNING]
> हर **Send message**, **Menu** और **Question** एक असली WhatsApp मैसेज भेजता है। ग्राहक का इंतज़ार किए बिना कई मैसेज की लाइन न बनाएँ, और इंसान तक पहुँचने का रास्ता हमेशा दें। देखें [WhatsApp बैन से बचें](/docs/ban-safety)।

## आगे क्या

- [Chatbot flow बनाएँ](/docs/flow-builder)
- [Flow gallery से शुरू करें](/docs/flow-gallery)
- [AI से ग्राहकों को जवाब दिलाएँ](/docs/ai-replies)
