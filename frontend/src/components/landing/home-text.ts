/*
 * Start page words. Khmer first (the default), English with ?lang=en. Keep both sides the same shape.
 * Only promise what the system really does: no made-up customers, reviews or numbers.
 */

export type HomeLang = "km" | "en";

type Pair = [title: string, text: string];

type HomeText = {
  otherLanguage: string;
  trial: string;
  trialDays: (days: number | null) => string;
  nav: { problems: string; how: string; pricing: string; faq: string; staff: string };
  hero: { kicker: string; title: string; text: string; demo: string; guest: string; promises: string[] };
  strip: string[];
  problems: { title: string; text: string; before: string; after: string; items: [before: string, after: string][] };
  grow: { title: string; text: string; items: Pair[] };
  start: { title: string; text: string; steps: Pair[] };
  features: { title: string; text: string; items: Pair[] };
  pricing: { title: string; text: string };
  faq: { title: string; items: Pair[] };
  close: { title: string; text: string; call: string };
};

export const HOME_TEXT: Record<HomeLang, HomeText> = {
  km: {
    otherLanguage: "English",
    trial: "សាកល្បងឥតគិតថ្លៃ",
    trialDays: (days) => (days ? `ប្រើឥតគិតថ្លៃ ${days} ថ្ងៃ` : "សាកល្បងឥតគិតថ្លៃ"),
    nav: { problems: "ហេតុអ្វី Roumdoul", how: "ចាប់ផ្ដើម", pricing: "តម្លៃ", faq: "សំណួរ", staff: "បុគ្គលិកចូល" },
    hero: {
      kicker: "ប្រព័ន្ធកុម្ម៉ង់តាម QR សម្រាប់ហាងកាហ្វេ និងភោជនីយដ្ឋាន",
      title: "ឈប់កត់ក្រដាស។ ភ្ញៀវកុម្ម៉ង់ខ្លួនឯង ហាងលក់បានលឿនជាងមុន។",
      text: "ភ្ញៀវស្កេន QR នៅលើតុ ការកុម្ម៉ង់ទៅដល់ផ្ទះបាយ អ្នកគិតលុយ និងទូរស័ព្ទរបស់អ្នកភ្លាមៗ។ ខុសតិច លុយមិនបាត់ ហើយអ្នកដឹងការលក់ថ្ងៃនេះ ទោះមិននៅហាងក៏ដោយ។",
      demo: "សាកកុម្ម៉ង់ជាភ្ញៀវ",
      guest: "មកញ៉ាំមែនទេ? ស្កេន QR នៅលើតុ ដើម្បីមើលម៉ឺនុយ។",
      promises: ["មិនត្រូវការកាតធនាគារ", "មិនបាច់ទិញឧបករណ៍ថ្មី", "យើងជួយរៀបចំជាមួយអ្នក"],
    },
    strip: ["ម៉ឺនុយ ខ្មែរ · English · 中文", "ដុល្លារ និងរៀល", "KHQR លើវិក្កយបត្រ", "សង្ខេបតាម Telegram", "ប្រើលើទូរស័ព្ទណាក៏បាន"],
    problems: {
      title: "ហាងរបស់អ្នកជួបរឿងទាំងនេះទេ?",
      text: "បញ្ហាតូចៗរាល់ថ្ងៃ បាត់ភ្ញៀវ បាត់ម្ហូប និងបាត់លុយ។ នេះជាអ្វីដែល Roumdoul ដោះស្រាយ។",
      before: "មុន",
      after: "ជាមួយ Roumdoul",
      items: [
        ["ភ្ញៀវលើកដៃហៅយូរ ទម្រាំមានអ្នកមកកត់ការកុម្ម៉ង់", "ភ្ញៀវស្កេន ហើយកុម្ម៉ង់ភ្លាម។ ហៅអ្នករត់តុ ឬសុំគិតលុយដោយចុចមួយដង។"],
        ["កត់ខុស ម្ហូបខុស ស្ករខុស ត្រូវធ្វើម្ដងទៀត", "ផ្ទះបាយឃើញដូចភ្ញៀវជ្រើសរើសផ្ទាល់ ទាំងទំហំ ស្ករ និងចំណាំ។"],
        ["បិទហាងហើយ លុយក្នុងបេឡាមិនគ្រប់", "វិក្កយបត្រនីមួយៗត្រូវបានកត់ទុក។ បញ្ចុះតម្លៃត្រូវការ PIN អ្នកគ្រប់គ្រង។ ចុងវេនឃើញលុយដែលគួរមាន។"],
        ["ម្ចាស់ហាងត្រូវនៅហាងពេញមួយថ្ងៃ ទើបដឹងរឿង", "មើលការលក់ពីទូរស័ព្ទ ហើយទទួលសង្ខេបតាម Telegram ពេលបិទហាង។"],
        ["គ្រឿងផ្សំអស់ ទាំងមិនដឹងមុន", "ស្តុកកាត់ដោយខ្លួនឯងពេលលក់ ហើយជូនដំណឹងមុនពេលអស់។"],
      ],
    },
    grow: {
      title: "មិនត្រឹមតែងាយស្រួល តែជួយឲ្យលក់បានច្រើន",
      text: "ម៉ឺនុយនៅលើទូរស័ព្ទភ្ញៀវ ជាអ្នកលក់ដែលមិនដែលភ្លេចផ្ដល់យោបល់។",
      items: [
        ["លក់បន្ថែមលើការកុម្ម៉ង់នីមួយៗ", "ពេលភ្ញៀវដាក់កាហ្វេ ម៉ឺនុយផ្ដល់យោបល់នំ ឬម្ហូបដែលទៅជាមួយ។ ម៉ឺនុយឈុតធ្វើឲ្យភ្ញៀវទិញច្រើនជាងមួយមុខ។"],
        ["តុទំនេរលឿនជាងមុន", "ភ្ញៀវមិនចាំម៉ឺនុយ មិនចាំកត់ មិនចាំវិក្កយបត្រ។ តុមួយទទួលភ្ញៀវបានច្រើនជុំក្នុងម៉ោងមមាញឹក។"],
        ["មតិល្អទៅ Google មតិមិនល្អមកអ្នក", "ក្រោយបង់ប្រាក់ ភ្ញៀវផ្ដល់ផ្កាយ។ 4–5 ផ្កាយ យើងអញ្ជើញទៅសរសេរនៅ Google។ 1–3 ផ្កាយ ផ្ញើមកអ្នកតាម Telegram ដើម្បីកែភ្លាម។"],
      ],
    },
    start: {
      title: "ចាប់ផ្ដើមបានក្នុងថ្ងៃតែមួយ",
      text: "មិនបាច់ដំឡើងអ្វី មិនបាច់រង់ចាំអ្នកបច្ចេកទេស។",
      steps: [
        ["ចុះឈ្មោះ", "បង្កើតគណនីហាងរបស់អ្នក។ មិនត្រូវការកាតធនាគារ។"],
        ["ដាក់ម៉ឺនុយ", "បញ្ចូលម្ហូប រូប និងតម្លៃ។ ឬផ្ញើម៉ឺនុយមកយើង យើងជួយរៀបចំ។"],
        ["បោះពុម្ព QR ដាក់លើតុ", "QR មួយសម្រាប់តុនីមួយៗ។ បើកអេក្រង់ផ្ទះបាយ ហើយចាប់ផ្ដើមលក់។"],
      ],
    },
    features: {
      title: "អ្វីដែលមាននៅក្នុងប្រព័ន្ធ",
      text: "មុខងារខ្លះអាស្រ័យលើគម្រោង។ មើលនៅផ្នែកតម្លៃ។",
      items: [
        ["ម៉ឺនុយ QR តាមតុ", "រូបភាព តម្លៃ ជម្រើស និងម៉ឺនុយឈុត ជាភាសាខ្មែរ អង់គ្លេស ឬចិន។"],
        ["អេក្រង់ផ្ទះបាយ និងបារ", "ថ្មី កំពុងធ្វើ រួចរាល់។ ម្ហូបនីមួយៗទៅកន្លែងរបស់វា មានសំឡេងរោទ៍ និងម៉ោងរាប់។"],
        ["កម្មវិធីអ្នករត់តុ", "ការហៅពីតុ ម្ហូបរួចរាល់ ម្ហូបអស់ និងកុម្ម៉ង់ជំនួសភ្ញៀវ។"],
        ["គិតលុយ និងវេនបេឡា", "ដុល្លារ និងរៀល KHQR កាត និងលុយដែលគួរមាននៅចុងវេន។"],
        ["វិក្កយបត្រ និងសំបុត្រផ្ទះបាយ", "ក្រដាស 80 mm ខ្មែរ និងអង់គ្លេស មានសរុបជារៀល និង KHQR របស់ហាង។"],
        ["ស្តុក", "គ្រឿងផ្សំកាត់ពេលលក់ ទំនិញចូល ខូច រាប់ស្តុក និងការជូនដំណឹង។"],
        ["របាយការណ៍ និងសាខា", "លក់ថ្ងៃនេះ ម្ហូបលក់ដាច់ ទាញចេញជា Excel និងប្រៀបធៀបសាខា។"],
        ["ប្លង់ហាង", "គូរតុរបស់អ្នក។ អ្នកគិតលុយឃើញតុណាមានភ្ញៀវ តុណារង់ចាំគិតលុយ។"],
      ],
    },
    pricing: {
      title: "តម្លៃច្បាស់លាស់ គ្មានថ្លៃលាក់",
      text: "គ្រប់គម្រោងមានម៉ឺនុយ QR និងអេក្រង់បុគ្គលិកទាំងអស់។ បង់ប្រចាំខែ ឬប្រចាំឆ្នាំ តាម ABA KHQR។",
    },
    faq: {
      title: "សំណួរដែលម្ចាស់ហាងសួរញឹកញាប់",
      items: [
        ["ភ្ញៀវត្រូវដំឡើងកម្មវិធីទេ?", "ទេ។ ស្កេន QR ដោយកាមេរ៉ាទូរស័ព្ទ ម៉ឺនុយបើកភ្លាម។"],
        ["ត្រូវទិញម៉ាស៊ីន ឬថេប្លេតថ្មីទេ?", "ទេ។ ប្រើទូរស័ព្ទ ថេប្លេត ឬកុំព្យូទ័រដែលមានស្រាប់។ ម៉ាស៊ីនបោះពុម្ព 80 mm ធម្មតាក៏ប្រើបាន។"],
        ["ភ្ញៀវខ្លះមិនចេះស្កេន ធ្វើម៉េច?", "អ្នករត់តុកុម្ម៉ង់ជំនួសពីទូរស័ព្ទរបស់គេ ហើយការកុម្ម៉ង់ទៅផ្ទះបាយដូចគ្នា។"],
        ["បុគ្គលិកអាចលុបវិក្កយបត្របានទេ?", "គ្មានអ្វីត្រូវបានលុបទេ។ ការលុបចោល សងប្រាក់ និងបញ្ចុះតម្លៃ ត្រូវការមូលហេតុ ហើយត្រូវបានកត់ទុកឲ្យអ្នកមើល។"],
        ["បើអ៊ីនធឺណិតដាច់?", "ប្រព័ន្ធត្រូវការអ៊ីនធឺណិត។ បើការភ្ជាប់រអាក់រអួល អេក្រង់នៅតែពិនិត្យការកុម្ម៉ង់ថ្មីដោយខ្លួនឯងរៀងរាល់ប៉ុន្មានវិនាទី។"],
        ["ចប់ការសាកល្បងហើយ យ៉ាងម៉េច?", "ជ្រើសគម្រោង ហើយបង់តាម ABA KHQR។ ម៉ឺនុយ តុ និងទិន្នន័យរបស់អ្នកនៅដដែល។"],
      ],
    },
    close: {
      title: "ឲ្យហាងរបស់អ្នកលក់បានស្រួលជាងនេះ ចាប់ពីថ្ងៃនេះ",
      text: "ចុះឈ្មោះដោយខ្លួនឯងក្នុងប៉ុន្មាននាទី ឬហៅមកយើង យើងនឹងរៀបចំម៉ឺនុយ និង QR ជាមួយអ្នក។",
      call: "ឬហៅមកយើង",
    },
  },
  en: {
    otherLanguage: "ខ្មែរ",
    trial: "Start free trial",
    trialDays: (days) => (days ? `Free for ${days} days` : "Free trial"),
    nav: { problems: "Why Roumdoul", how: "Get started", pricing: "Pricing", faq: "FAQ", staff: "Staff sign in" },
    hero: {
      kicker: "QR ordering for cafés and restaurants",
      title: "Stop writing orders on paper. Guests order themselves, your shop sells faster.",
      text: "Guests scan the QR code on the table and the order goes straight to the kitchen, the cashier and your phone. Fewer mistakes, no missing cash, and you see today's sales even when you're not in the shop.",
      demo: "Try ordering as a guest",
      guest: "Here to eat? Scan the QR code on your table to see the menu.",
      promises: ["No bank card needed", "No new hardware", "We set it up with you"],
    },
    strip: ["Menus in ខ្មែរ · English · 中文", "Dollars and riel", "KHQR on the receipt", "Telegram summary", "Works on any phone"],
    problems: {
      title: "Does this happen in your shop?",
      text: "Small problems every day cost you guests, food and cash. This is what Roumdoul fixes.",
      before: "Before",
      after: "With Roumdoul",
      items: [
        ["Guests wave for a long time before anyone takes the order", "Guests scan and order right away. Calling a waiter or asking for the bill is one tap."],
        ["Orders written wrong, wrong sugar, dishes made twice", "The kitchen sees exactly what the guest picked: size, sugar and notes."],
        ["At closing, the cash drawer doesn't add up", "Every bill is recorded. Discounts need a manager PIN. Each shift ends with the cash you should have."],
        ["The owner has to be in the shop all day to know what's going on", "Check sales from your phone and get a Telegram summary when the shop closes."],
        ["Ingredients run out without warning", "Stock goes down by itself with each sale and warns you before it runs out."],
      ],
    },
    grow: {
      title: "Not just easier. It helps you sell more.",
      text: "A menu on the guest's phone is a salesperson that never forgets to suggest something.",
      items: [
        ["More on every order", "When a guest adds a coffee, the menu suggests a cake or dish that goes with it. Set menus get guests buying more than one item."],
        ["Tables free up faster", "No waiting for the menu, the order or the bill. One table serves more guests in the busy hours."],
        ["Good reviews go to Google, bad ones come to you", "After paying, guests give stars. 4–5 stars are invited to review you on Google. 1–3 stars come to you on Telegram so you can fix it."],
      ],
    },
    start: {
      title: "Up and running in one day",
      text: "Nothing to install, no technician to wait for.",
      steps: [
        ["Sign up", "Create your shop's account. No bank card needed."],
        ["Add your menu", "Enter dishes, photos and prices. Or send us your menu and we help set it up."],
        ["Print the QR codes", "One QR code per table. Open the kitchen screen and start selling."],
      ],
    },
    features: {
      title: "What's in the system",
      text: "Some parts depend on the plan. See Pricing.",
      items: [
        ["QR menu on every table", "Photos, prices, options and set menus, in Khmer, English or Chinese."],
        ["Kitchen and bar screen", "New, Preparing, Ready. Each dish goes to its own station, with a chime and a timer."],
        ["Waiter app", "Calls from tables, dishes ready to serve, sold-out items, and ordering for a guest."],
        ["Cashier and cash drawer", "Dollars and riel, KHQR, card, and the cash you should have at the end of a shift."],
        ["Receipts and kitchen tickets", "80 mm paper in Khmer and English, riel total and your shop's KHQR."],
        ["Stock", "Ingredients deducted on each sale, deliveries, waste, counts and alerts."],
        ["Reports and branches", "Today's sales, best sellers, export to Excel, and branch comparison."],
        ["Floor plan", "Draw your tables. The cashier sees which are busy and which are waiting to pay."],
      ],
    },
    pricing: {
      title: "Clear prices, no hidden fees",
      text: "Every plan includes the QR menu and all staff screens. Pay monthly or yearly with ABA KHQR.",
    },
    faq: {
      title: "What shop owners ask us",
      items: [
        ["Do guests need to install an app?", "No. They scan the QR code with the phone camera and the menu opens."],
        ["Do I need to buy new devices?", "No. Use the phones, tablets or computers you already have. A normal 80 mm receipt printer works too."],
        ["What about guests who can't scan?", "The waiter orders for them from their own phone, and it goes to the kitchen the same way."],
        ["Can staff delete a bill?", "Nothing is ever deleted. Voids, refunds and discounts need a reason and are recorded for you to see."],
        ["What if the internet drops?", "The system needs internet. If the connection is unstable, screens keep checking for new orders every few seconds."],
        ["What happens after the free trial?", "Pick a plan and pay with ABA KHQR. Your menu, tables and data stay as they are."],
      ],
    },
    close: {
      title: "Make selling easier in your shop, starting today",
      text: "Sign up yourself in a few minutes, or call us and we'll set up your menu and QR codes with you.",
      call: "Or call us",
    },
  },
};
