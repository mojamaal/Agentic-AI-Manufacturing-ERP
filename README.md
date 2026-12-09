<div align="center">

# Calitrade — Agentic AI Manufacturing ERP

**An ERP that doesn't just record the factory. It watches it, explains it, and prepares the next move for you to approve.**

Designed and built by **[Mohammed Jamaal Rushdi](https://github.com/mojamaal)** · AI Full Stack Engineer

![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB-112%20tables-003545?logo=mariadb&logoColor=white)
![Gemini](https://img.shields.io/badge/Gemini-3.1%20Flash--Lite-4F46E5?logo=googlegemini&logoColor=white)
![Node.js](https://img.shields.io/badge/Node.js-memory%20service-339933?logo=nodedotjs&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![License](https://img.shields.io/badge/License-view%20only-red)

![Agentic AI Manufacturing ERP: dashboard, AI chat and copilot panel](docs/screenshots/hero.webp)

**~20,000 lines of code · 112 database tables · 12 specialist agents · 31 data tools · 11 approval-gated actions · 13 user roles**

[AI copilot](#the-ai-copilot) · [Architecture](#how-the-agent-works) · [ERP tour](#erp-tour) · [Engineering highlights](#engineering-highlights) · [Run it](#run-it-locally) · [About me](#about-the-developer)

</div>

---

## At a glance

A garment factory turns fabric into shipped cartons through merchandising, costing, procurement, planning, cutting, sewing, inspection and export. Most manufacturers run this on spreadsheets and phone calls, so problems surface when it is already too late.

**Calitrade** runs the whole chain in one system, built around how a Sri Lankan apparel manufacturer works, and puts an agentic copilot on top of it:

| Ask | The system |
|---|---|
| *"Why is MO-00003 at risk?"* | Lists the causes with record numbers and figures, separating **recorded facts** from **predictions** |
| *"Can we accept 5,000 T-shirts by 15 February?"* | Checks materials, lead times and line capacity, then drafts the purchase order, planning task and quality checkpoint |
| *"Which materials are short?"* | Nets open orders against stock and incoming purchases and links to the records |
| *"Open sales orders"* (spoken) | Navigates there, hands-free |

## What this project demonstrates

| Skill | Evidence in this repository |
|---|---|
| **Agentic AI engineering** | A tool-calling loop with streaming, an orchestrator over 12 specialist areas, and human-in-the-loop actions ([`includes/ai/`](includes/ai/)) |
| **LLM API integration** | Gemini over REST with server-sent events, function calling, thought-signature replay and clear failure handling ([`gemini.php`](includes/ai/gemini.php), [`engine.php`](includes/ai/engine.php)) |
| **AI safety by design** | Tools filtered by the user's role, permissions re-checked on the server, and changes that wait for approval |
| **Agent memory** | Long-term memory with TencentDB Agent Memory, isolated per user and role by a router I wrote ([`memory-gateway/`](memory-gateway/)) |
| **Full-stack delivery** | Schema, business engines, double-entry accounting, REST and streaming endpoints, and a hand-built responsive UI |
| **Domain modelling** | A real manufacturing workflow where stock, cost and the ledger stay consistent |

## The AI copilot

### A copilot on every screen

Docked at the bottom of every page, opened with **Ctrl+K**, and aware of the screen you are on.

![Copilot panel docked over the dashboard](docs/screenshots/ai-dock.webp)

### A full chat workspace

Searchable history, pinned chats, document attachments, exportable answers and long-term memory.

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/ai-chat-welcome.webp"><img src="docs/screenshots/ai-chat-welcome.webp" alt="AI chat start screen"></a><br><b>Chat workspace</b><br>Suggestions that match the user's role.</td>
<td width="50%" valign="top"><a href="docs/screenshots/ai-chat.webp"><img src="docs/screenshots/ai-chat.webp" alt="Root cause analysis of a late order"></a><br><b>Explains why</b><br>Root causes with evidence, labelled actual or prediction.</td>
</tr>
</table>

### It prepares the work. You approve it.

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/ai-order-feasibility.webp"><img src="docs/screenshots/ai-order-feasibility.webp" alt="Order feasibility check"></a><br><b>Order feasibility</b><br>One request, a verdict and a plan.</td>
<td width="50%" valign="top"><a href="docs/screenshots/ai-approvals.webp"><img src="docs/screenshots/ai-approvals.webp" alt="Proposed actions waiting for approval"></a><br><b>Approval cards</b><br>Every proposed change is shown in full before it happens.</td>
</tr>
</table>

Three autonomy modes: **asks before acting** (default), **acts on its own** within the user's permissions, and **answers only**.

### Proactive, not just reactive

![Daily AI briefing](docs/screenshots/ai-briefing.webp)

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/ai-agents.webp"><img src="docs/screenshots/ai-agents.webp" alt="Specialist agents"></a><br><b>Specialist agents</b><br>Merchandising, costing, material, planning, cutting, sewing, quality, workforce, maintenance, finance, dispatch and business intelligence.</td>
<td width="50%" valign="top"><a href="docs/screenshots/ai-tasks.webp"><img src="docs/screenshots/ai-tasks.webp" alt="Tasks and approvals queue"></a><br><b>Tasks and approvals</b><br>One queue for decisions and follow-ups.</td>
</tr>
</table>

### Voice commands

![Voice command in the copilot panel](docs/screenshots/ai-voice.webp)

Press **Alt+V** and speak. Questions are answered and read aloud, in English, Sinhala or Tamil with the language model on.

| Say (English) | What happens |
|---|---|
| "Open sales orders", "Go to payroll" | Opens that page, if your role can see it |
| "New chat", "Close copilot" | Controls the copilot |
| "Approve it", "Reject it" | Decides the one waiting proposal, after a click to confirm |
| "Read that again", "Stop" | Controls spoken replies |

<sub>Screens show demo data for a fictional manufacturer. Copilot answers pictured here come from the built-in offline mode, which uses the same ERP tools without a language model.</sub>

## How the agent works

```mermaid
flowchart LR
    U[User<br/>text · voice · document] --> O[Orchestrator<br/>Gemini 3.1 Flash-Lite]
    M[(Long-term memory<br/>per user + role)] <--> O
    O -->|read tools, filtered by role| E[(ERP database)]
    O -->|proposes a change| P[Approval card]
    P -->|authorised user approves| W[Business engine<br/>transaction + audit log]
    W --> E
    N[Monitoring checks] --> B[Daily briefing & alerts]
    E --> N
```

| Design decision | Why |
|---|---|
| **One orchestrator, specialist tool sets** | Cheaper and more predictable than a swarm of model processes, with the same separation of concerns |
| **Writes are proposals** | The model never touches the database directly; changes go through the same business engines as the screens |
| **Permissions enforced twice** | Tools are filtered before the model sees them and checked again when a call or approval arrives |
| **Offline data mode** | Without an API key, a router calls the same tools, so the product stays useful and demonstrable |
| **A memory process per user** | The open-source memory gateway does not filter recall by user, so a router gives each user and role an isolated store |

## ERP tour

![Management dashboard](docs/screenshots/dashboard.webp)

### From customer order to the factory floor

![Manufacturing order with production pipeline](docs/screenshots/manufacturing-order.webp)

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/bill-of-materials.webp"><img src="docs/screenshots/bill-of-materials.webp" alt="Bill of materials"></a><br><b>Bill of materials</b><br>Consumption by size and colour, with wastage and standard cost.</td>
<td width="50%" valign="top"><a href="docs/screenshots/mrp.webp"><img src="docs/screenshots/mrp.webp" alt="Material requirement planning"></a><br><b>Material requirement planning</b><br>What to buy, from whom, and by when.</td>
</tr>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/rfq-comparison.webp"><img src="docs/screenshots/rfq-comparison.webp" alt="Supplier quote comparison"></a><br><b>Quote comparison</b><br>Price, lead time and on-time record before awarding.</td>
<td width="50%" valign="top"><a href="docs/screenshots/fabric-rolls.webp"><img src="docs/screenshots/fabric-rolls.webp" alt="Fabric roll reconciliation"></a><br><b>Fabric rolls</b><br>Roll-level tracking, reconciled against stock.</td>
</tr>
</table>

### Planning and production

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/planning.webp"><img src="docs/screenshots/planning.webp" alt="Production planning timeline"></a><br><b>Line scheduling</b><br>Capacity, timeline and early warning.</td>
<td width="50%" valign="top"><a href="docs/screenshots/work-study.webp"><img src="docs/screenshots/work-study.webp" alt="Work study and line balancing"></a><br><b>Work study</b><br>SMV, line balancing, bottlenecks and piece rates.</td>
</tr>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/time-and-action.webp"><img src="docs/screenshots/time-and-action.webp" alt="Time and action plan"></a><br><b>Time and action</b><br>Milestones that track delivery risk.</td>
<td width="50%" valign="top"><a href="docs/screenshots/cutting.webp"><img src="docs/screenshots/cutting.webp" alt="Cutting order"></a><br><b>Cutting</b><br>Actual fabric use against plan.</td>
</tr>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/quality-control.webp"><img src="docs/screenshots/quality-control.webp" alt="Quality control"></a><br><b>Quality control</b><br>Defects by type, line and order.</td>
<td width="50%" valign="top"><a href="docs/screenshots/finished-goods.webp"><img src="docs/screenshots/finished-goods.webp" alt="Finished goods"></a><br><b>Finished goods</b><br>Size and colour grid with reservations.</td>
</tr>
</table>

### Knowing the numbers

<table>
<tr>
<td width="50%" valign="top"><a href="docs/screenshots/costing.webp"><img src="docs/screenshots/costing.webp" alt="Production costing"></a><br><b>Production costing</b><br>Planned against actual cost per garment.</td>
<td width="50%" valign="top"><a href="docs/screenshots/owner-summary.webp"><img src="docs/screenshots/owner-summary.webp" alt="Owner summary"></a><br><b>Owner summary</b><br>The monthly questions, answered on one page.</td>
</tr>
</table>

### Built for the shop floor too

![Mobile views](docs/screenshots/mobile.webp)

## Engineering highlights

| Challenge | How it is solved |
|---|---|
| **Fabric is measured in metres, garments in pieces** | One stock engine handles decimal materials and whole-piece goods, with a running balance on every movement |
| **A recipe that changes by size and colour** | Versioned bills of materials with size- and colour-specific consumption and field-level change history |
| **True cost per garment** | Material issues, worker-hours and overhead flow into work-in-progress, then into finished goods |
| **Books that agree with the warehouse** | Business events post balanced journals: raw materials → WIP → finished goods → cost of sales |
| **Quality gates that cannot be skipped** | Only inspection-passed pieces can be packed, and only packed pieces enter finished goods |
| **Concurrency and integrity** | Transactions, `SELECT … FOR UPDATE` row locking and race-safe document numbering |
| **Streaming on a classic PHP stack** | Server-sent events end to end, releasing the session lock so the rest of the app stays responsive |
| **Accountability** | An audit trail for stock, recipes, output, approvals and AI-proposed actions |

## Modules

| Area | Capabilities |
|---|---|
| **Merchandising** | Buyer requirements, tech packs, sampling stages, quotations, CMT / FOB / OEM / ODM orders, buyer-owned materials |
| **Sales & export** | Customers, credit control, delivery notes, packing lists, shipments, commercial invoices, collections, returns |
| **Planning** | Line scheduling, capacity, material planning, time and action, work study and line balancing |
| **Production** | Manufacturing orders, fabric rolls, cutting, bundle scanning, hourly output, WIP by stage |
| **Quality** | Incoming, cutting, inline and final inspection, defect analysis, rework, AQL sampling |
| **Stores & procurement** | RFQs and quote comparison, purchase approvals, goods receipt, three-way invoice matching, stock counts |
| **Finance** | Planned vs actual cost, order margins, general ledger, P&L, balance sheet, receivables and payables |
| **People & plant** | Attendance, payroll with EPF / ETF / APIT, advances, skills and training, machines, maintenance, spare parts |

## Security

Role-based access control · prepared statements throughout · CSRF protection · escaped output, including model replies · hashed passwords · login lockout · security headers · web-blocked configuration · API keys kept out of version control

## Tech stack

**Backend:** PHP 8.2 (no framework), PDO, MariaDB / MySQL (InnoDB)
**AI:** Gemini 3.1 Flash-Lite, function calling, server-sent events, TencentDB Agent Memory (Node.js)
**Frontend:** Server-rendered HTML, vanilla JavaScript, Web Speech API, custom CSS design system, SVG charts

```
includes/ai/     agent loop, tools, actions, monitoring, memory client, copilot UI
includes/        business engines: stock, sales, purchasing, accounting, manufacturing, payroll
api/             streaming chat and copilot endpoints
ai/              chat, briefing, agents and approvals screens
memory-gateway/  per-user memory router
merch/  mfg/  sales/  purchasing/  warehouse/  finance/  hr/  reports/
database/        schema, installer and workflow-driven demo data
```

## Run it locally

Requires XAMPP (PHP 8.2+ with cURL, and MariaDB). Clone into `htdocs/calitrade-ai`, start Apache and MySQL, then:

```bash
git clone https://github.com/mojamaal/Agentic-AI-Manufacturing-ERP.git calitrade-ai
cd calitrade-ai
php database/install.php --force     # creates (or DROPS and recreates) the `calitrade_ai` database with demo data
```

Open http://localhost/calitrade-ai/ and sign in with **admin / admin123** (local demo only; other roles such as `tharindu`, `dilani` or `ayesha` use `demo123`).

**Turn on the language model:** create a key in Google AI Studio and paste it under **Settings → AI copilot**, or set `GEMINI_API_KEY`. Questions and the records needed to answer them are then sent to Google's Gemini API.

**Long-term memory (optional, Node 22.16+):**

```bash
php database/ai_setup.php            # once: creates config/ai.local.json
cd memory-gateway && npm install && npm start
```

**Scheduled monitoring (optional):** run `php bin/ai_monitor.php` from Task Scheduler or cron.

## About the developer

### Mohammed Jamaal Rushdi — AI Full Stack Engineer

I build AI into the places where work actually happens. Not a chatbot bolted onto the side, but an assistant that reads live business data, explains what is going wrong, prepares the fix and waits for a person to say yes.

This project is how I like to work:

- **Start from the business problem.** I modelled a manufacturer from buyer enquiry to balance sheet before putting AI on top of it.
- **Make AI trustworthy.** Evidence behind answers, permissions on every tool, approval before action.
- **Own the whole stack.** Database design, business logic, LLM integration, voice, memory, security and UI/UX.
- **Keep it practical.** It runs on an ordinary web server, and stays useful when the model is unavailable.

**I'm open to AI engineering and full-stack roles.** If you are building AI that has to be correct, not just impressive, let's talk: [github.com/mojamaal](https://github.com/mojamaal)

## License

Copyright © 2026 Mohammed Jamaal Rushdi. **All Rights Reserved.** Published for viewing and portfolio evaluation only. See [LICENSE](LICENSE).
