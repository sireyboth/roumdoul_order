import type { Lang, Names } from "./types";

/** Languages the guest screens are written in, with their own name (for the picker). */
export const LANGUAGES: Record<Lang, string> = { km: "ខ្មែរ", en: "English", zh: "中文" };

export function isLang(value: unknown): value is Lang {
  return typeof value === "string" && value in LANGUAGES;
}

/** The best name for a language: that one, then English, then Khmer (same order as the server). */
export function pick(names: Names | null | undefined, lang: Lang): string {
  if (!names) return "";
  return names[lang] || names.en || names.km || names.zh || "";
}

/** The second line under a name: English under Khmer or Chinese, Khmer under English. Empty when the same. */
export function otherName(names: Names | null | undefined, lang: Lang): string {
  const main = pick(names, lang);
  const other = pick(names, lang === "en" ? "km" : "en");
  return other && other !== main ? other : "";
}

const text = {
  table: { km: "តុ", en: "Table", zh: "桌号" },
  add: { km: "បន្ថែម", en: "Add", zh: "添加" },
  addToOrder: { km: "បន្ថែមទៅការកុម្ម៉ង់", en: "Add to order", zh: "加入订单" },
  soldOut: { km: "អស់ហើយ", en: "Sold out", zh: "已售完" },
  required: { km: "ត្រូវជ្រើសរើស", en: "Required", zh: "必选" },
  optional: { km: "ស្រេចចិត្ត", en: "Optional", zh: "可选" },
  pickUpTo: { km: "ជ្រើសបានដល់", en: "Pick up to", zh: "最多可选" },
  note: { km: "កំណត់ចំណាំ (ឧ. មិនដាក់ខ្ទឹម)", en: "Note (e.g. no onion)", zh: "备注（例如：不要洋葱）" },
  viewOrder: { km: "មើលការកុម្ម៉ង់", en: "View order", zh: "查看订单" },
  yourOrder: { km: "ការកុម្ម៉ង់របស់អ្នក", en: "Your order", zh: "您的订单" },
  subtotal: { km: "សរុបរង", en: "Subtotal", zh: "小计" },
  vat: { km: "អាករ", en: "VAT", zh: "增值税" },
  service: { km: "សេវា", en: "Service charge", zh: "服务费" },
  total: { km: "សរុប", en: "Total", zh: "合计" },
  send: { km: "ផ្ញើការកុម្ម៉ង់", en: "Send order", zh: "提交订单" },
  sending: { km: "កំពុងផ្ញើ...", en: "Sending...", zh: "正在提交..." },
  sent: { km: "បានផ្ញើការកុម្ម៉ង់ទៅផ្ទះបាយហើយ", en: "Order sent to the kitchen", zh: "订单已发送到厨房" },
  orderNote: { km: "កំណត់ចំណាំសម្រាប់ការកុម្ម៉ង់ (ស្រេចចិត្ត)", en: "Note for the whole order (optional)", zh: "整单备注（可选）" },
  myOrders: { km: "ការកុម្ម៉ង់របស់ខ្ញុំ", en: "My orders", zh: "我的订单" },
  callWaiter: { km: "ហៅអ្នករត់តុ", en: "Call waiter", zh: "呼叫服务员" },
  waiterComing: { km: "អ្នករត់តុនឹងមកឆាប់ៗ", en: "A waiter is on the way", zh: "服务员马上就来" },
  requestBill: { km: "សុំវិក្កយបត្រ", en: "Request bill", zh: "请求结账" },
  billComing: { km: "វិក្កយបត្រនឹងមកដល់ឆាប់ៗ", en: "Your bill is on the way", zh: "账单马上送到" },
  orderNo: { km: "ការកុម្ម៉ង់", en: "Order", zh: "订单" },
  st_placed: { km: "បានទទួល", en: "Received", zh: "已接单" },
  st_accepted: { km: "បានទទួល", en: "Received", zh: "已接单" },
  st_preparing: { km: "កំពុងរៀបចំ", en: "Preparing", zh: "制作中" },
  st_ready: { km: "រួចរាល់", en: "Ready", zh: "已备好" },
  st_served: { km: "បានបម្រើ", en: "Served", zh: "已上菜" },
  st_completed: { km: "បានបញ្ចប់", en: "Completed", zh: "已完成" },
  st_cancelled: { km: "បានលុបចោល", en: "Cancelled", zh: "已取消" },
  visitTotal: { km: "សរុបការកុម្ម៉ង់ទាំងអស់", en: "Total so far", zh: "目前合计" },
  tryAgain: { km: "មានបញ្ហា។ សូមព្យាយាមម្តងទៀត។", en: "Something went wrong. Please try again.", zh: "出了点问题，请再试一次。" },
  empty: { km: "មិនទាន់មានអ្វីនៅឡើយ", en: "Nothing added yet", zh: "还没有添加任何东西" },
  close: { km: "បិទ", en: "Close", zh: "关闭" },
  paidThanks: { km: "បានបង់ប្រាក់ហើយ សូមអរគុណ!", en: "Paid, thank you!", zh: "已付款，谢谢！" },
  seeYou: { km: "សង្ឃឹមថានឹងបានជួបលោកអ្នកម្តងទៀត។", en: "We hope to see you again soon.", zh: "期待您再次光临。" },
  discount: { km: "បញ្ចុះតម្លៃ", en: "Discount", zh: "折扣" },
  bill: { km: "វិក្កយបត្រ", en: "Bill", zh: "账单" },
  paid: { km: "បានបង់", en: "Paid", zh: "已付" },
  leftToPay: { km: "នៅសល់ត្រូវបង់", en: "Left to pay", zh: "待付" },
  search: { km: "ស្វែងរកម្ហូប ភេសជ្ជៈ...", en: "Search food, drinks...", zh: "搜索菜品、饮品..." },
  noResults: { km: "រកមិនឃើញទេ", en: "Nothing matches your search", zh: "没有找到相关内容" },
  menu: { km: "ម៉ឺនុយ", en: "Menu", zh: "菜单" },
  goesWellWith: { km: "ញ៉ាំជាមួយនេះក៏ឆ្ងាញ់ដែរ", en: "Goes well with", zh: "搭配推荐" },
  addedToOrder: { km: "បានបន្ថែមទៅការកុម្ម៉ង់", en: "Added to your order", zh: "已加入订单" },
  noThanks: { km: "ទេ អរគុណ", en: "No thanks", zh: "不用了，谢谢" },
  youMightLike: { km: "អ្នកប្រហែលជាចូលចិត្ត", en: "You might also like", zh: "您可能还喜欢" },
  orderSent: { km: "បានផ្ញើការកុម្ម៉ង់!", en: "Order sent!", zh: "订单已提交！" },
  orderSentText: { km: "ផ្ទះបាយបានទទួលហើយ។ តាមដានការកុម្ម៉ង់របស់អ្នកនៅខាងក្រោម។", en: "The kitchen has it. Follow your order below.", zh: "厨房已收到。您可以在下方查看订单进度。" },
  locTitle: { km: "សូមបើកទីតាំង", en: "Share your location", zh: "请共享您的位置" },
  locTitleFar: { km: "អ្នកនៅក្រៅហាង", en: "Outside the shop", zh: "您不在店内" },
  locTitleProblem: { km: "រកទីតាំងមិនបាន", en: "Location not available", zh: "无法获取位置" },
  locWhy: {
    km: "ហាងនេះទទួលការកុម្ម៉ង់តែពីភ្ញៀវនៅក្នុងហាងប៉ុណ្ណោះ។ ទូរស័ព្ទរបស់អ្នកនឹងផ្ញើទីតាំងម្តង ដើម្បីបញ្ជាក់ថាអ្នកនៅទីនេះ។",
    en: "This shop only takes orders from guests inside. Your phone shares its location once to confirm you are here.",
    zh: "本店只接受店内顾客的订单。您的手机会共享一次位置，以确认您在店内。",
  },
  locAllow: { km: "អនុញ្ញាត និងបន្ត", en: "Allow and continue", zh: "允许并继续" },
  locChecking: { km: "កំពុងពិនិត្យទីតាំង...", en: "Checking your location...", zh: "正在确认位置..." },
  locDenied: {
    km: "ទីតាំងត្រូវបានបិទ។ សូមបើកការអនុញ្ញាតទីតាំងសម្រាប់គេហទំព័រនេះ (ចុចរូបសោរនៅលើរបារអាសយដ្ឋាន) ហើយព្យាយាមម្តងទៀត។",
    en: "Location is blocked. Allow location for this page (tap the lock icon next to the address), then try again.",
    zh: "位置权限已被阻止。请允许此页面使用位置（点击地址栏旁的锁形图标），然后再试一次。",
  },
  locUnavailable: {
    km: "រកទីតាំងមិនឃើញទេ។ សូមបើក GPS / Location នៅលើទូរស័ព្ទ ហើយព្យាយាមម្តងទៀត។",
    en: "Your location could not be found. Turn on Location (GPS) on your phone and try again.",
    zh: "无法找到您的位置。请打开手机的定位（GPS），然后再试一次。",
  },
  locTooFar: {
    km: "អ្នកហាក់ដូចជានៅក្រៅហាង។ ការកុម្ម៉ង់អាចផ្ញើបានតែពីក្នុងហាងប៉ុណ្ណោះ។ ប្រសិនបើអ្នកនៅទីនេះ សូមព្យាយាមម្តងទៀត ឬសួរបុគ្គលិក។",
    en: "You seem to be outside the shop. Orders can only be sent from inside. If you are here, try again or ask a staff member.",
    zh: "您似乎不在店内。订单只能在店内提交。如果您在店内，请再试一次或询问店员。",
  },
  locInsecure: {
    km: "ទំព័រនេះមិនអាចសួរទីតាំងបានទេ។ សូមសួរបុគ្គលិក។",
    en: "This page cannot ask for your location. Please ask a staff member.",
    zh: "此页面无法获取您的位置。请询问店员。",
  },
  tryAgainBtn: { km: "ព្យាយាមម្តងទៀត", en: "Try again", zh: "再试一次" },
  askStaff: { km: "ឬហៅបុគ្គលិកដោយផ្ទាល់ — គេអាចកុម្ម៉ង់ឱ្យអ្នកបាន។", en: "Or wave to a staff member: they can order for you.", zh: "或者直接招呼店员，他们可以帮您点单。" },
  locOnlyOrder: { km: "ប្រើតែពេលផ្ញើការកុម្ម៉ង់ប៉ុណ្ណោះ", en: "Only used when you send an order", zh: "仅在提交订单时使用" },
  language: { km: "ភាសា", en: "Language", zh: "语言" },
  rateTitle: { km: "តើអ្វីៗល្អទេ?", en: "How was everything?", zh: "一切都满意吗？" },
  rateHint: { km: "ចុចលើផ្កាយ", en: "Tap the stars", zh: "请点击星星评分" },
  rateComment: { km: "ប្រាប់យើងបន្ថែម (ស្រេចចិត្ត)", en: "Tell us more (optional)", zh: "多说几句（可选）" },
  rateSend: { km: "ផ្ញើមតិ", en: "Send feedback", zh: "提交评价" },
  rateThanks: { km: "អរគុណសម្រាប់មតិរបស់អ្នក!", en: "Thank you for your feedback!", zh: "感谢您的评价！" },
  rateSorry: {
    km: "សុំទោសដែលមិនទាន់ល្អឥតខ្ចោះ។ អ្នកគ្រប់គ្រងនឹងអានមតិរបស់អ្នក។",
    en: "Sorry it wasn't perfect. The manager will read your note.",
    zh: "很抱歉没能让您完全满意。经理会认真阅读您的意见。",
  },
  rateGoogleAsk: { km: "តើអ្នកអាចចែករំលែកវានៅលើ Google បានទេ? វាជួយយើងបានច្រើន។", en: "Would you share it on Google? It helps us a lot.", zh: "愿意在 Google 上分享吗？这对我们帮助很大。" },
  rateGoogle: { km: "វាយតម្លៃយើងនៅលើ Google", en: "Review us on Google", zh: "在 Google 上评价我们" },
  stars: { km: "ផ្កាយ", en: "stars", zh: "星" },
  setBadge: { km: "ឈុត", en: "Set", zh: "套餐" },
  setSaves: { km: "សន្សំបាន", en: "You save", zh: "立省" },
  pickOne: { km: "ជ្រើស ១", en: "Pick 1", zh: "选 1 项" },
  inSet: { km: "ក្នុងឈុត", en: "in the set", zh: "套餐内" },
  cartEmptyText: { km: "ជ្រើសម្ហូបពីម៉ឺនុយ ដើម្បីចាប់ផ្តើម", en: "Pick something from the menu to start", zh: "从菜单中挑选一样开始吧" },
} satisfies Record<string, Record<Lang, string>>;

export function t(key: keyof typeof text, lang: Lang): string {
  return text[key][lang];
}
