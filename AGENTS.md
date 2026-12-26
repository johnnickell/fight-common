# Fight Common agent instructions

## Work routing

For “What's next?”, `next`, or an unqualified `/ask-matt`, start at the [Board](planning/tasks/BOARD.md).
Read the current human decision and active work; if there is no active work, use the first executable ready TASK.
Check the [Wayfinder index](planning/wayfinder/README.md) for map status and frontier pointers. Follow
[lightweight routing](planning/CONVENTIONS.md#lightweight-work-routing) for offline validation and bounded reads.
Recommend and stop. Do not load execution guidance, dispatch work or change files just to answer.

## Execution and substantive planning

Read the selected record and applicable local rules below. Check current source, Git state and project commands;
preserve unrelated work. Use the [glossary](GLOSSARY.md) for vocabulary and only the relevant section of the
[project profile](planning/agents/project-profile.md) for Common's commands, package rules or exceptions.
[CLAUDE.md](CLAUDE.md) points here. Ordinary work needs no private provider checkout.

| Work | Read |
|---|---|
| Plan or update records | [Planning](docs/engineering/standards/Planning.md) and [Conventions](planning/CONVENTIONS.md) |
| Design or change behavior | [Architecture](docs/engineering/standards/Architecture.md) and [Naming](docs/engineering/standards/Naming.md) |
| Write or review PHP | [PHP](docs/engineering/standards/PHP.md) and [convention checks](docs/engineering/PHP_CONVENTIONS.md) |
| Work on HTTP or UI | [HTTP](docs/engineering/standards/HTTP.md) or [Frontend](docs/engineering/standards/Frontend.md), as applicable |
| Implement and verify | [Testing](docs/engineering/standards/Testing.md); [local tooling](docs/engineering/LOCAL_TOOLING.md) for runtime or build receipts |
| Assess work | [Review](docs/engineering/standards/Review.md) and [QA](docs/engineering/standards/QA.md) |
| Select a checkout or deliver | [Delivery](docs/engineering/standards/Delivery.md); read release, deploy or cleanup procedures only for that operation |
| Use installed shared skills | [Common workflow binding](planning/agents/shared-workflows.md) for target substitutions and handoffs |
| Change or adopt standards | [Governance](docs/engineering/standards/Governance.md) and the [adoption record](docs/engineering/STANDARDS.md) |

Follow the current request's authority. A recommendation, local commit or successful gate grants no publication
or independent verdict. Keep pending Review/QA nonterminal in the owning record and keep scratch/evidence ignored.
Apply documented exceptions only within scope; explain conflicts with tooling rather than weakening checks.
Keep affected component contracts and glossary definitions current.

Write the result or needed action first. Use familiar words and explain necessary terms. Preserve exact commands,
requirements, uncertainty and quoted evidence; remove repetition and check clarity before sending.
