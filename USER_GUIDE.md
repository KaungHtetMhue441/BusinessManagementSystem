# Business Manager — အသုံးပြုသူ လမ်းညွှန်

Restaurant၊ KTV နဲ့ Grocery လုပ်ငန်းအတွက် အရောင်း၊ ငွေ၊ အကြွေး၊ ပစ္စည်းစာရင်း စီမံတဲ့ system ဖြစ်ပါတယ်။ ငွေကြေးက RM (ဒသမ ၂ နေရာ)၊ အချိန်က Malaysia စံတော်ချိန် ဖြစ်ပြီး Tax မကောက်ပါ။

Screen ပေါ်က ခလုတ်နာမည်တွေကို **စာလုံးမည်း** နဲ့ ရေးထားပါတယ်။

## ၁. ဝင်ခြင်း

1. Browser မှာ `http://localhost:3001` ကို ဖွင့်ပါ။ (`127.0.0.1` နဲ့ဆိုရင် login မရပါ။)
2. Email နဲ့ password ထည့်ပြီး **Sign in** နှိပ်ပါ။
3. ထွက်ချင်ရင် ညာဘက်အပေါ်က **Log out** နှိပ်ပါ။
4. Password ပြောင်းချင်ရင် ညာဘက်အပေါ်က ကိုယ့်နာမည်ကို နှိပ်ပါ။ Password အသစ်က အနည်းဆုံး ၁၂ လုံး ဖြစ်ရပါမယ်။

ဘယ်ဘက် menu မှာ ကိုယ်သုံးခွင့်ရှိတဲ့ စာမျက်နှာတွေပဲ ပေါ်ပါတယ်။ ဖုန်းမှာဆိုရင် ☰ ကို နှိပ်ပါ။

## ၂. စသုံးခင် တစ်ကြိမ် ပြင်ဆင်ရန်

အောက်ပါ အစဉ်အတိုင်း လုပ်ပါ။

1. **Users** → **New user** နဲ့ ဝန်ထမ်းအကောင့် ဖွင့်ပြီး role ရွေးပါ။
2. **Products** → **New category** (Business: Shared / Restaurant / KTV / Grocery)။
3. **Products** → **New product** (အပိုင်း ၃)။
4. **Inventory** → **Adjust stock** နဲ့ လက်ရှိ stock ကို ထည့်ပါ။ Unit cost ပါ ထည့်ပါ။ Stock မရှိရင် Goods ပစ္စည်းကို ရောင်းလို့ မရပါ။
5. **Restaurant** → **New table**။
6. **KTV** → **New room** (တစ်နာရီနှုန်း) နဲ့ **New companion**။
7. **Customers** → **New customer**။ အကြွေးပေးမယ်ဆိုရင် credit limit နဲ့ အကြွေးဟောင်း ထည့်ပါ။

## ၃. Products (ပစ္စည်း)

| Type | ဘယ်အတွက် | Stock |
|---|---|---|
| Goods | ဝယ်ပြီး ပြန်ရောင်းတဲ့ပစ္စည်း | ရောင်းရင် အလိုအလျောက် လျော့ |
| Raw material | ချက်ပြုတ်ရာမှာ သုံးတဲ့ ကုန်ကြမ်း | **Record usage** နဲ့ ကိုယ်တိုင် လျှော့၊ ရောင်းလို့မရ |
| Menu item | ဟင်းပွဲ၊ ဖျော်ရည် | Stock မမှတ် |

- ဖြည့်ရမှာ: Name၊ SKU (ကိုယ်ပိုင် code)၊ Barcode (ရှိရင်)၊ Category၊ Base unit၊ Selling price။
- **Pack units**: ဥပမာ Base unit က can ဖြစ်ပြီး 1 case = 24 can ဆိုရင် unit `case`၊ Qty `24` နဲ့ ဈေး ထည့်ပါ။
- ပြင်ချင်ရင် **Open** နှိပ်ပါ။ မရောင်းတော့ရင် Archive လုပ်ပါ (stock 0 ဖြစ်မှ ရပါတယ်)။
- Category ပြင်ချင်ရင် **Edit categories** → **Edit** → **Save category**။

## ၄. Grocery အရောင်း

1. **Grocery** ကို ဖွင့်ပါ။
2. Barcode scan ဖတ်ပါ (သို့) နာမည်ရှာပြီး ပစ္စည်းကို နှိပ်ပါ။
3. Quantity နဲ့ unit ပြင်ပါ။ မလိုရင် **Remove**။
4. ချက်ချင်း ငွေရှင်းမယ်ဆိုရင် **Save and take payment**။ ခဏ ထားမယ်ဆိုရင် **Save order** (အပေါ်က **Held** မှာ ပြန်ဖွင့်ပါ)။
5. ငွေရှင်းပြီးရင် **Print receipt**၊ နောက်တစ်ယောက်အတွက် **New sale**။

## ၅. ငွေရှင်းခြင်း (Take payment)

- Payment method: Cash၊ Bank transfer၊ QR payment၊ Card။
- နှစ်မျိုးခွဲပေးရင် **Split payment**။
- **Cash received** မှာ လက်ခံငွေ ရိုက်ရင် ပြန်အမ်းငွေ ပြပါတယ်။
- ပြီးရင် **Complete sale** နှိပ်ပါ။

**အကြွေးရောင်းရန်**

1. Order မှာ Customer ရွေးပြီး သိမ်းပါ။
2. Amount ကို ပေးသလောက်ပဲ ထားပါ (လုံးဝ မပေးရင် `0`)။ ကျန်ငွေက **On credit** ဖြစ်ပါတယ်။
3. **Complete sale** နှိပ်ပါ။
4. Credit limit ကျော်ရင် **Request approval** နှိပ်ပါ။ Admin က **Orders** စာမျက်နှာမှာ **Approve** လုပ်ပြီးမှ **Complete sale** ကို ထပ်နှိပ်ပါ။

Blocked ဖြစ်နေတဲ့ customer ကို အကြွေးရောင်းလို့ မရပါ။

## ၆. Orders

- **New order** → Order type ရွေး (Grocery sale / Restaurant dine-in / Takeaway) → ပစ္စည်းထည့် → **Save order**။
- Status: **Open** (မရှင်းရသေး)၊ **Completed**၊ **Cancelled**၊ **Voided**။
- **Cancel order** — ငွေမရှင်းရသေးတဲ့ order ကို ဖျက်သိမ်းခြင်း။
- **Void** — ရှင်းပြီးသား order ကို ပြန်ဖျက်ခြင်း။ အကြောင်းပြချက် ထည့်ရပြီး stock၊ ငွေ၊ အကြွေး ပြန်လှည့်ပေးပါတယ်။ အကြွေး တစ်စိတ်တစ်ပိုင်း ဆပ်ပြီးသားဆိုရင် အဲဒီ repayment ကို အရင် Reverse လုပ်ပါ။
- Discount (RM) ကွက်က ခွင့်ပြုထားသူအတွက်ပဲ ပေါ်ပါတယ်။

## ၇. Restaurant

1. လွတ်နေတဲ့ စားပွဲမှာ **Open order** နှိပ်ပါ။
2. ဟင်းပွဲထည့်ပြီး **Save order**။
3. ထပ်မှာရင် စားပွဲပေါ်က order number ကို နှိပ်၊ ထည့်ပြီး သိမ်းပါ။
4. စားပွဲရွှေ့ချင်ရင် order ထဲက **Table** ကို ပြောင်းပါ။
5. **Take payment** ပြီးရင် (သို့) order cancel ရင် စားပွဲ ပြန်လွတ်ပါတယ်။

## ၈. KTV

1. အခန်းလွတ်မှာ **Open session** နှိပ်ပါ။
2. **Session** ထဲမှာ:
   - **Add companion** — နာရီအရေအတွက် ထည့်ပါ။ မှားရင် **Void**။
   - **Switch room** — အခန်းပြောင်းခြင်း။
   - **Order / add items** — အစားအသောက် ထည့်ခြင်း။
3. ပြီးရင် **Close & bill**။ အခန်းခကို မိနစ်အလိုက် (နာရီနှုန်း ÷ 60) တွက်ပြီး bill ထဲ ထည့်ပါတယ်။
4. Order ကို ဖွင့်ပြီး **Take payment**။ Session မပိတ်မချင်း ငွေရှင်းလို့ မရပါ။

အခန်းကို Cleaning / Maintenance ထားချင်ရင် **Edit** → Status ပြောင်းပါ။

## ၉. Customers နဲ့ အကြွေး

Customer နာမည်ကို နှိပ်ရင် အကြွေးစာရင်းနဲ့ history မြင်ရပါတယ်။

- **Receive payment** — အကြွေးဆပ်ငွေ လက်ခံခြင်း။ အဟောင်းဆုံးအကြွေးကို အရင်နှုတ်ပါတယ်။ အကြွေးထက် ပိုလက်ခံလို့ မရပါ။
- **Reverse** (History ထဲ) — မှားလက်ခံထားတဲ့ ငွေကို ပြန်ဖျက်ခြင်း။
- **Credit limit** — အကြွေးပေးနိုင်တဲ့ အများဆုံးပမာဏ။
- **Add old debt** — system မသုံးခင်က အကြွေးဟောင်း။ မှားရင် **Cancel**။
- **Edit** — အချက်အလက်ပြင်ခြင်း သို့ Blocked ထားခြင်း။

## ၁၀. Purchases (ပစ္စည်းဝယ်)

1. Supplier အသစ်ဆိုရင် **New supplier**။ ပြင်ချင်ရင် **Edit suppliers**။
2. **New purchase** → supplier၊ ပစ္စည်း၊ Qty၊ unit၊ တစ်ခုဈေး → **Save draft**။
3. ပစ္စည်းရောက်ရင် **Open** → **Receive into stock**။ ဒီအဆင့်မှ stock တိုးပြီး ပြန်ပြင်လို့ မရတော့ပါ။
4. Supplier ကို ငွေချေရင် **Pay supplier** (အရစ်ကျ ပေးလို့ရ)။ မှားရင် **Reverse**။

**ပစ္စည်း ပြန်ပို့ရန် (Supplier return)**

1. Receive ပြီးသား purchase ကို **Open** ပါ။
2. **Return goods** အောက်မှာ ပြန်ပို့မယ့် အရေအတွက်နဲ့ အကြောင်းပြချက် ထည့်ပါ။
3. **Return to supplier** နှိပ်ပါ။

- Stock လျော့ပြီး supplier ကို ပေးရန်ကျန်ငွေထဲက ဝယ်ဈေးအတိုင်း နှုတ်ပါတယ်။
- ပြန်ပို့တန်ဖိုးက ပေးရန်ကျန်ထက် များရင် payment ကို အရင် **Reverse** လုပ်ပါ။
- Stock ထဲ မရှိတော့တဲ့ ပမာဏကို ပြန်ပို့လို့ မရပါ။
- Return ကို ပြန်ဖျက်လို့ မရပါ။

## ၁၁. Inventory (ပစ္စည်းစာရင်း)

- **Record usage** — ကုန်ကြမ်း သုံးစွဲမှု မှတ်ခြင်း။
- **Adjust stock** — ရေတွက်ကွာဟမှု၊ ပျက်စီးမှု။ တိုးရင် `+`၊ လျော့ရင် `-`။ အကြောင်းပြချက် ထည့်ရပါမယ်။
- **Movements** — ပစ္စည်းတစ်ခုချင်း အဝင်အထွက် history။

Stock အနုတ် မဖြစ်နိုင်ပါ။

## ၁၂. Payments နဲ့ Dashboard

- **Payments** — ရွေးထားတဲ့နေ့ရဲ့ ငွေအဝင်အထွက်နဲ့ method အလိုက် စုစုပေါင်း။ နေ့စဉ် ငွေစာရင်း ပိတ်ရင် သုံးပါ။
- **Dashboard** — ဒီနေ့အရောင်း၊ ဖွင့်ထားတဲ့ order၊ အကြွေး၊ စားပွဲ/အခန်း၊ ရောင်းအကောင်းဆုံး၊ Low stock (10 အောက်)။ Stock လုံးဝကုန်တဲ့ (0) ပစ္စည်းက Low stock မှာ မပေါ်ပါ။

## ၁၃. Reports

Daily sales၊ Product sales၊ Debt aging၊ Stock valuation၊ Stock movements၊ Purchases by supplier၊ Customer statement၊ Supplier payments ပါဝင်ပါတယ်။

ရက်စွဲရွေးပြီး **Export CSV** (Excel အတွက်) သို့ **Export PDF** (print / ပေးပို့ရန်) နှိပ်ပါ။

## ၁၄. Users၊ Roles၊ Audit logs

- **Manage** — အမည်၊ role၊ status (Active / Inactive / Suspended)၊ password reset။ User ကို ဖျက်မရဘဲ Inactive ထားရပါတယ်။
- **Roles** — permission အမှန်ခြစ်ပြီး **Save permissions**။ **Add role** နဲ့ အသစ်ဖွင့်နိုင်ပါတယ်။
- **Audit logs** — ဘယ်သူ ဘယ်အချိန် ဘာလုပ်ခဲ့လဲ။

**Role အလိုက် မူလခွင့်ပြုချက်** (Roles စာမျက်နှာမှာ ပြောင်းထားရင် ကွာနိုင်ပါတယ်)

| Role | လုပ်နိုင်တာ |
|---|---|
| Super Admin | အားလုံး |
| Admin | Role ဖန်တီး/ပြင်/ဖျက် ကလွဲလို့ အားလုံး |
| Manager | လုပ်ငန်းပိုင်း အများစု။ User စီမံခြင်း၊ credit limit၊ credit approve၊ audit logs မပါ |
| Cashier | ရောင်း၊ ငွေလက်ခံ၊ customer အသစ်ထည့်။ Discount၊ cancel၊ void မပါ |
| Staff | Order ယူ၊ restaurant/KTV/grocery၊ ကုန်ကြမ်းသုံးစွဲမှတ်။ ငွေမကိုင် |
| Accountant | ကြည့်ရှု၊ ငွေပေးချေမှု၊ reports/export၊ audit logs |

## ၁၅. နေ့စဉ် လုပ်ရိုးလုပ်စဉ်

1. Docker Desktop ဖွင့်ပြီး server တွေ run ပါ။
2. အရောင်းလုပ်ပါ။
3. ပိတ်ချိန်မှာ **Open** order ကျန်မကျန် စစ်ပါ။
4. **Payments** ထဲက Cash စုစုပေါင်းကို လက်ထဲကငွေနဲ့ တိုက်ပါ။
5. Database backup ယူပြီး အခြား drive / cloud မှာ copy ထားပါ: `./backup-db.sh` (Git Bash၊ project folder ထဲ)။

**Server run နည်း** (terminal သီးသန့်စီ)

```bash
docker compose --env-file backend/.env up -d --wait
cd backend && php artisan serve
cd frontend && npm run dev
```

## ၁၆. အဆင်မပြေရင်

| ပြဿနာ | ဖြေရှင်းနည်း |
|---|---|
| Login မရ | `localhost:3001` သုံးထားလား စစ်ပါ။ အကောင့် Inactive ဖြစ်နေလား Admin ကို မေးပါ။ အကြိမ်များစွာ မှားရင် ခဏစောင့်ပါ |
| Menu / ခလုတ် မပေါ် | Role မှာ ခွင့်မရှိလို့ ဖြစ်ပါတယ် |
| "Not enough … in stock" | **Inventory** မှာ stock စစ်ပြီး purchase receive သို့ adjust လုပ်ပါ |
| ပစ္စည်း ရောင်းစာရင်းမှာ မပေါ် | Inactive သို့ Raw material ဖြစ်နေလား စစ်ပါ |
| Page မပွင့် | Docker Desktop နဲ့ server နှစ်ခု run နေလား စစ်ပါ |
