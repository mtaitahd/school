# RIPOTI: UBORESHAJI MRADI "KONA YA HISABATI" KUWA MFUMO WA SHULE NYINGI (MULTI-SCHOOL)

**Tarehe:** 07 Septemba 2026
**Kwa:** CEO
**Kutoka:** Timu ya Uendelezaji
**Somo:** Mpango wa Kubadilisha Mradi kuwa Mfumo wa Shule Nyingi

---

## 1. MUHTASARI WA MRADI WA SASA

Mradi wetu **"Kona Ya Hisabati"** (smartmathconner.co.tz) ni jukwaa la kujifunza hisabati kwa watoto wa chekechea na madarasa ya 1-2 nchini Tanzania. Kwa sasa mfumo una:

- **Watumiaji 4 aina:** Admin, Mwalimu, Mzazi, Mtoto
- **Vipengele 30+:** Usimamizi wa wanafunzi, kazi za masomo, ripoti za maendeleo, SMS, malipo, n.k.
- **Ujuzi wa lugha 2:** Kiingereza na Kiswahili
- **Mifumo ya malipo:** M-Pesa, Tigo Pesa, Halopesa, Airtel Money, kadi
- **Data: Jedwali 32+ za database**

### Tatizo Kuu
Mfumo wa sasa **unafanya kazi kwa shule moja tu.** Hakuna uwezekano wa kusajili shule nyingi au kuwapa kila shule data yake ya kipekee.

---

## 2. VIPENGELE VINAVYOHITAJI KUTEKELEZWA

### 2.1 Msingi wa Mfumo wa Shule Nyingi (Multi-Tenancy) — *Hatua ya 1*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **Usajili wa Shule** | Fomu ya kusajili shule mpya (jina, nembo, anwani, mtawala) | **Muhtasari** |
| **`school_id` kwenye Jedwali Zote** | Kuongeza kitambulisho cha shule kwenye jedwali zote 32+ | **Muhtasari** |
| **Uwiano wa Data (Data Isolation)** | Kila shule iona data yake tu — wanafunzi, malipo, masomo | **Muhtasari** |
| **Meneja wa Shule (Super Admin)** | Mtumiaji mwenye uwezo wa kusimamia shule zote | **Muhtasari** |
| **Usajili wa Mtawala wa Shule** | Kila shule awe na admin wake mwenyewe | **Muhtasari** |
| **Upangaji Bei wa Kila Shule** | Bei tofauti kwa kila shuleulingana na idadi ya wanafunzi | **Muhtasari** |
| **Nembo na rangi za shule** | Kila shule iweze kuweka nembo na rangi zake | High |

### 2.2 Usimamizi wa Wanafunzi — *Hatua ya 2*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **Kusajili Shule Mpya** | Admin wa shule aweze kuongeza walimu, wazazi, wanafunzi | **Muhtasari** |
| **Kuagiza Wanafunzi (Import)** | Kuweza kupakia orodha ya wanafunzi kwa Excel kwa kila shule | High |
| **Klasa za Shule** | Kila shule iwe na madarasa yake ya kipekee | High |
| **Kufunga Wanafunzi na Darasa** | Kuunganisha wanafunzi na madarasa kwa kila shule | High |

### 2.3 Mafunzo na Shahada — *Hatua ya 3*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **Maudhui ya Shule** | Shule ziweze kuweka masomo/mazoezi yake ya kipekee | High |
| **Ripoti za Shule** | Ripoti za maendeleo kwa kila shule kwa mtawala | **Muhtasari** |
| **Ripoti kwa Wazazi** | Ripoti za mtoto mmoja mmoja kwa shule yake | High |
| **Ulinganishaji (Benchmarking)** | Kulinganisha mafanikio kati ya madarasa ya shule moja | Medium |

### 2.4 Malipo na Usajili — *Hatua ya 4*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **Usajili wa Shule Online** | Fomu ya mtandaoni kwa shule kujisajili | **Muhtasari** |
| **Malipo ya Shule** | Shule lipa ada ya miaka / kila mwezi | **Muhtasari** |
| **Uthibitisho wa Malipo** | Admin athibitishe malipo ya shule | High |
| **Bili ya Shule** | Kila shule ipate bili ya matumizi yake | Medium |
| **Mpango wa Bei Tofauti** | Bei tofauti kwa shule ndogo, kati, kubwa | **Muhtasari** |

### 2.5 Uendeshaji wa Mawasiliano — *Hatua ya 5*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **SMS kwa Kila Shule** | SMS ziende kwa wazazi wa shule husika tu | High |
| **Arifa za Shule** | Tangazo la shule lionekane na watu wa shule hiyo tu | High |
| **Ujumbe kati ya Shule** | Mawasiliano kati ya admin wa shule na timu yetu | Medium |

### 2.6 Usalama na Udhibiti — *Hatua ya 6*

| Kipengele | Maelezo | Umuhimu |
|-----------|---------|---------|
| **Uthibitishaji wa Data** | Kuhakikisha shule A haioni data ya shule B | **Muhtasari** |
| **Kufungia Shule** | Uwezo wa kufungia shule isiyolipa | High |
| **Kumbukumbu za Shule** | Log za vitendo kwa kila shule | Medium |
| **Ulinzi wa Data** | Backup ya data kwa kila shule | High |

---

## 3. KANZI LA UTEKELEZAJI (Implementation Roadmap)

### Hatua ya 1: Msingi (Miezi 2-3)
- Kuongeza `school_id` kwenye jedwali zote
- Kuunda mfumo wa usajili wa shule
- Kuunda admin panel ya kusimamia shule nyingi
- Kurekebisha authentication kuwa na `school_id`
- Kuunda mfumo wa data isolation

### Hatua ya 2: Usimamizi (Miezi 1-2)
- Kurekebisha usimamizi wa wanafunzi kwa kila shule
- Kurekebisha madarasa na kufunga
- Kuongeza import ya Excel kwa kila shule

### Hatua ya 3: Mafunzo (Miezi 1-2)
- Kurekebisha dashboard za kila shule
- Kuongeza ripoti za shule
- Kurekebisha assignment kwa kila shule

### Hatua ya 4: Malipo (Miezi 1-2)
- Kuunda mfumo wa malipo ya shule
- Kuunda bei tofauti
- Kuunda bili na ripoti za malipo

### Hatua ya 5: Mawasiliano (Miezi 1)
- Kurekebisha SMS kuwa na `school_id`
- Kurekebisha arifa kwa kila shule

### Hatua ya 6: Usalama (Miezi 1)
- Kuthibitisha data isolation
- Kuongeza backup systems
- Kufanya security audit

---

## 4. UKUBWA WA TIMU INAYOHITAJI

| Nafasi | Idadi | Jukumu |
|--------|-------|--------|
| Msimamizi wa Mradi | 1 | Kusimamia utekelezaji wote |
| Msanidi Programu wa Backend (PHP) | 2 | Kurekebisha database, API, authentication |
| Msanidi Programu wa Frontend (JS/CSS) | 1 | Kurekebisha UI kwa kila shule |
| Mdadisi wa Database | 1 | Kurekebisha jedwali na queries |
| Mdadisi wa Usalama | 1 | Kuhakikisha data isolation na usalama |
| **Jumla** | **6** | |

---

## 5. UFASIRI WA BIASHARA (Business Model)

### Mpango wa Bei (Pricing Model)

#### A. Ada ya Usajili (Setup Fee)
| Aina ya Shule | Ada ya Usajili | Maelezo |
|---------------|----------------|---------|
| Shule Ndoga (chini ya wanafunzi 100) | **TZS 500,000** | Usajili + ufungaji |
| Shule ya Kati (100-500 wanafunzi) | **TZS 1,000,000** | Usajili + ufungaji + mafunzo |
| Shule Kubwa (zaidi ya 500 wanafunzi) | **TZS 2,000,000** | Usajili + ufungaji + mafunzo + msaidizi wa kipekee |

#### B. Ada ya Mwezi (Monthly Subscription)
| Aina ya Shule | Ada ya Mwezi | Kila Mwanafunzi |
|---------------|--------------|-----------------|
| Shule Ndoga | **TZS 50,000/mwezi** | TZS 500/mwanafunzi/mwezi |
| Shule ya Kati | **TZS 150,000/mwezi** | TZS 400/mwanafunzi/mwezi |
| Shule Kubwa | **TZS 300,000/mwezi** | TZS 350/mwanafunzi/mwezi |

#### C. Ada ya Mwaka (Annual Discount)
| Aina ya Shule | Ada ya Mwaka | Akiba |
|---------------|--------------|-------|
| Shule Ndoga | **TZS 480,000/mwaka** | Akiba ya TZS 120,000 (20%) |
| Shule ya Kati | **TZS 1,440,000/mwaka** | Akiba ya TZS 360,000 (20%) |
| Shule Kubwa | **TZS 2,880,000/mwaka** | Akiba ya TZS 720,000 (20%) |

#### D. Huduma za Ziada (Add-ons)
| Huduma | Bei | Maelezo |
|--------|-----|---------|
| SMS Nyingi | TZS 50/sms | Baada ya SMS 500 za bure kwa mwezi |
| Storage Nyingi | TZS 20,000/mwezi | Baada ya GB 5 za bure |
| Ripoti Maalum | TZS 100,000/mwaka | Ripoti za kiteknolojia |
| Mafunzo ya Walimu | TZS 200,000/mara | Mafunzo ya siku 2 |
| USSD Access | TZS 300,000/mwezi | Upatikanaji wa USSD |

### Mapato Yanayotarajiwa (Revenue Projections)

#### Mwaka 1 (Miezi 12)
| Kipengele | Thamani |
|-----------|---------|
| Shule 20 zinasajiliwa | — |
| Ada za usajili | TZS 20,000,000 |
| Ada za mwezi ( wastani TZS 100,000) | TZS 24,000,000 |
| Huduma za ziada | TZS 5,000,000 |
| **Jumla ya Mapato Mwaka 1** | **TZS 49,000,000** |

#### Mwaka 3 (Miezi 36)
| Kipengele | Thamani |
|-----------|---------|
| Shule 100 zinasajiliwa | — |
| Ada za usajili | TZS 100,000,000 |
| Ada za mwezi (wastani TZS 120,000) | TZS 144,000,000 |
| Huduma za ziada | TZS 30,000,000 |
| **Jumla ya Mapato Mwaka 3** | **TZS 274,000,000** |

---

## 6. GHARAMA ZA UTEKELEZAJI

### Gharama za Maendeleo
| Kipengele | Gharama |
|-----------|---------|
| Timu ya maendeleo (6 watu, miezi 8) | TZS 96,000,000 |
| Seva na miundombinu | TZS 12,000,000 |
| Uthibitishaji na usalama | TZS 5,000,000 |
| Mafunzo na ushauri | TZS 3,000,000 |
| **Jumla ya Gharama** | **TZS 116,000,000** |

### Gharama za Kila Mwezi (Baada ya Kuzindua)
| Kipengele | Gharama/Mwezi |
|-----------|---------------|
| Seva na hosting | TZS 500,000 |
| SMS API | TZS 300,000 |
| Usaidizi wa Wateja | TZS 400,000 |
| Uhifadhi na backup | TZS 200,000 |
| **Jumla ya Gharama/Mwezi** | **TZS 1,400,000** |

---

## 7. VIPENGELE VYA BONASI (Features za Kuvutia Shule)

### Kwa Shule:
1. **Dashibodi ya Mwalimu Mkuu** — Kuona hali ya shule yote kwa macho moja
2. **Ripoti za Wanafunzi** — Ripoti za maendeleo kwa kila darasa
3. **Mawasiliano na Wazazi** — SMS na arifa za mtandaoni
4. **Uongozi wa Masomo** — Mpango wa masomo na hatua za mafunzo
5. **Uthibitishaji wa Mahudhurio** — Kuweka taarifa za ushiriki
6. **Ripoti za Fedha** — Mapato na matumizi ya shule

### Kwa Walimu:
7. **Uongozi wa Kazi za Nyumbani** — Kuagiza kazi kwa wanafunzi
8. **Ulinganishaji wa Wanafunzi** — Kuona wanafunzi bora na wanaohitaji msaada
9. **Ufungaji wa Mawazo** — Kuweka mawazo kwa wazazi
10. **Mafunzo ya Mtandaoni** — Video na nyaraka za mafunzo

### Kwa Wazazi:
11. **Mpango wa Mtoto** — Kuona maendeleo ya mtoto wao kwa wakati halisi
12. **Ujumbe na Mwalimu** — Kuwasiliana na mwalimu wa mtoto
13. **Malipo ya Mtandaoni** — Kulipa ada kupitia simu
14. **Ripoti za Majaribio** — Matokeo ya mitihani na mashindano

### Kwa Wanafunzi:
15. **Mazoezi 37+ Aina** — Shughuli tofauti za kujifunza
16. **Lugha 2** — Kiingereza na Kiswahili
17. **Sauti na Picha** — Mafunzo kwa njia ya sauti na picha
18. **Nyota na Alama** — Motisha ya kupata nyota na zawadi

---

## 8. MAAMUZI YANAYOHITAJIKA KUTOKA CEO

### Maamuzi Muhimu:
1. **Kubali mpango huu?** Ndiyo / Hapana / Fanya marekebisho
2. **Bei zinakubalika?** Badilisha / Kubali / Majadiliano
3. **Anza lini?** Mara moja / Baada ya miezi 2 / Baada ya miezi 6
4. **Timu ndogo au kubwa?** Timu ya ndani / Nje ya nchi / Mchanganyiko
5. **Soko la lengo?** Dar es Salaam pekee / Mikoani / Kote Tanzania / Nchi jirani
6. **Jina jipya la bidhaa?** Kuweka jina jipya kwa bidhaa ya shule nyingi?

### Mapendekezo:
- **Anza na Dar es Salaam** — Shule nyingi zaidi ziko hapa
- **Toa siku 30 za majaribio bure** — Kuvutia shule kwanza
- **Fanya uuzaji kupitia mitandao** — Facebook, WhatsApp, LinkedIn
- **Kisha panua mikoani** — Baada ya mafanikio Dar es Salaam
- **Kisha nchi jirani** — Kenya, Uganda, Rwanda (baada ya mwaka 1)

---

## 9. HITIMISHO

Mradi "Kona Ya Hisabati" una msingi imara na vipengele vingi vinavyofanya kazi vizuri. Kubadilisha kuwa mfumo wa shule nyingi ni hatua kubwa lakini inawezekana na italeta mapato makubwa zaidi.

**Mpango huu unategemea:**
- Miezi 8 ya uendelezaji
- Gharama ya TZS 116,000,000 ya uendelezaji
- Timu ya watu 6
- Mapato ya TZS 49,000,000 mwaka wa kwanza
- Mapato ya TZS 274,000,000 mwaka wa tatu

**Tafadhali fanya maamuzi juu ya hatua zinazofuata.**

---

*Ripoti hii imeandaliwa na timu ya uendelezaji.*
*Tarehe: 07/09/2026*
