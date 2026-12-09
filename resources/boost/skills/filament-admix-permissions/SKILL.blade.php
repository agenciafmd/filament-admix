---
name: filament-admix-permissions
description: 'Use this skill whenever working with access control in the admix panel — Grupos (roles), `role_id`, administrators, the generic `ResourcePolicy`, the `PermissionRegistry`, custom record/header actions that need their own permission (`getExtraPermissions()` + `->authorize()`), a package-specific Policy, or tests that act as a restricted user. Do not use it for the Form/Table layout itself (see `filament-admix-form-fields` / `filament-admix-table-conventions`) or for scaffolding a whole new package (see `creating-filament-admix-package`).'
license: MIT
metadata:
    author: agenciafmd
---

# Grupos e permissões do Admix

O controle de acesso do painel é **automático**: um pacote novo não precisa de config, Policy nem AuthServiceProvider.
Basta o Plugin estar registrado no painel (declarado em `extra.laravel.filament-admix-plugins` do `composer.json` do pacote, ou em `config/filament-admix.php` → `plugins`): as permissões de cada Resource aparecem no formulário
de Grupos (`RoleResource`) e já passam a valer em navegação, páginas, actions e bulk actions.

## Modelo de dados

- `roles`: `is_active`, `name`, `permissions` (json, lista de chaves de permissão), timestamps e softDeletes — model
  `Agenciafmd\Admix\Models\Role`
- `users.role_id`: nullable, FK para `roles` com `restrictOnDelete()` — um grupo por usuário
- **`role_id` nulo = Administrador** (acesso total). Use `$user->isAdmin()`; nunca compare `role_id` manualmente
- grupo inativo ou excluído (soft delete) = **sem acesso nenhum** (nunca vira administrador)
- checagem: `$user->hasPermission(string $permission): bool`

## Chave de permissão

O formato é `"{ResourceClass}@{ability}"`, gerado por `PermissionRegistry::permissionKey($resource, $ability)`. Ex.:
`Agenciafmd\Articles\Resources\Articles\ArticleResource@update`.

As abilities padrão são agrupadas: cada checkbox cobre vários métodos de policy chamados pelo Filament
(`PermissionRegistry::ABILITY_MAP`).

| ability (checkbox)  | métodos cobertos                                  | aparece quando                                         |
|---------------------|---------------------------------------------------|--------------------------------------------------------|
| view (visualizar)   | viewAny, view                                     | sempre                                                 |
| create (criar)      | create, replicate                                 | sempre                                                 |
| update (atualizar)  | update, reorder                                   | sempre                                                 |
| delete (deletar)    | delete, deleteAny, forceDelete, forceDeleteAny    | sempre                                                 |
| restore (restaurar) | restore, restoreAny                               | o Model usa `SoftDeletes`                              |
| audit (auditoria)   | gate `audit` (e `restoreAudit` junto com update)  | o Resource tem `AuditsRelationManager` em `getRelations()` |

O rótulo do grupo no formulário é `navigationGroup » pluralModelLabel` do Resource. Traduza os labels no `pt_BR.json`
do pacote.

O formulário de Grupos usa o campo `PermissionMatrix` (`Agenciafmd\Admix\Resources\Forms\Components`) no atributo
`permissions`: uma linha por Resource, uma coluna por ability padrão e a coluna "Outros" com as abilities extras; ao
salvar, chaves de Resources que não estão mais no painel são descartadas.

Resource aninhado (`$parentResource`) ganha linha própria na matriz, sem o grupo de navegação do pai. O
RelationManager que lista os filhos no Resource pai só aparece com a permissão de visualizar do filho.

## Como funciona

- `Agenciafmd\Admix\Permissions\PermissionRegistry` (singleton) lê `Filament::getPanel('admix')->getResources()` e monta
  a lista de permissões (`groups()`), o mapa model → resource e a chave de cada ability (`permissionFor()`)
- `Agenciafmd\Admix\Policies\ResourcePolicy` é registrada no `FilamentPanelProvider::bootPermissions()` para o model de
  cada Resource **que ainda não tem policy**. A decisão acontece no `before()`; os métodos existem explicitamente
  porque o Filament só consulta a policy quando `method_exists()` — `__call` não funciona
- um `Gate::before` global resolve as abilities extras (`getExtraPermissions()`)
- colunas editáveis (`ToggleColumn`, `SelectColumn`, `TextInputColumn`, `CheckboxColumn`) ignoram policies no
  Filament; o admix as desabilita globalmente com `Gate::denies('update', $record)`. Se a tabela chamar `->disabled()`
  na coluna, isso sobrescreve o padrão — inclua a checagem de `update` na sua condição
- somente administradores alteram/excluem administradores e veem o campo de grupo no formulário de Usuários; quem não
  é administrador cria usuários com o próprio grupo e não altera o grupo de ninguém; ninguém troca o próprio grupo

## Permissões extras: `getExtraPermissions()`

Quando o Resource tem uma action própria (enviar, aprovar, exportar...), declare a ability no Resource com o método
estático `getExtraPermissions()`, que retorna `['ability' => 'label']`. A ability vira um checkbox a mais no grupo do
Resource, com a chave `{ResourceClass}@{ability}`.

@boostsnippet('Example of getExtraPermissions in PostalResource', 'php')
/**
 * @return array{send: string}
 */
public static function getExtraPermissions(): array
{
    return [
        'send' => __('send'),
    ];
}
@endboostsnippet

Na action, proteja com `->authorize('ability')` — o Filament checa a ability contra o record (ou o model, em header
actions) e esconde/bloqueia a action sem permissão. Declarar a ability sem o `authorize()` não protege nada.

@boostsnippet('Example of an action protected by an extra permission', 'php')
Action::make('send')
    ->translateLabel()
    ->authorize('send')
    ->icon(Heroicon::PaperAirplane)
    ->link()
    ->action(function (Postal $record): void {
        // ...
    }),
@endboostsnippet

Regras:

- o nome da ability é camelCase, em inglês, e **não** pode repetir uma ability padrão (`view`, `create`, `update`,
  `delete`, `restore`, `audit`) nem um método de policy (`viewAny`, `deleteAny`...)
- o label é traduzido com `__()` em minúsculas (ex.: `"send": "enviar"` no `lang/pt_BR.json` do pacote), seguindo o
  padrão "pode {label}" das abilities padrão
- a action continua usando `->visible()`/`->hidden()` para regras de negócio; `->authorize()` é só para permissão

## Resource só para administradores: `isAdministratorsOnly()`

O Resource que declara `public static function isAdministratorsOnly(): bool` retornando `true` fica restrito aos
administradores e sai da matriz de permissões dos Grupos. O admix usa isso em `OrganizationResource` (sempre) e em
`RoleResource` (com a tenancy ligada).

## Acessar como (impersonate)

A action `Agenciafmd\Admix\Resources\Users\Actions\ImpersonateAction` (na tabela e na edição de Usuários) deixa o
administrador entrar no painel como outro usuário, para ver o que ele vê:
- fica desligada por padrão; ligue com `filament-admix.impersonate` (env `ADMIX_IMPERSONATE`);
- só administradores usam, e só com usuários com grupo, ativos e com acesso ao painel (`$user->canImpersonate($target)`);
- o id do administrador fica na sessão; `User::isImpersonating()` diz se a sessão é de impersonate;
- um banner no topo do painel tem o botão "Voltar para minha conta" (rota `filament.admix.impersonation.leave`), que
  volta para o administrador; se ele perdeu o acesso de administrador, a sessão é encerrada.

## Organizações (tenancy)

A tenancy usa a tenancy nativa do Filament e vem desligada (`filament-admix.tenancy.enabled`, env `ADMIX_TENANCY`).
Com ela desligada, nada muda. Ligada:

- **URLs:** ficam `/admix/{organization:slug}/...`; o model é `Agenciafmd\Admix\Models\Organization` e o vínculo é muitos-para-muitos
  (`organization_user`, `$user->organizations()`);
- **administrador** (sem grupo) acessa todas as organizações e gerencia Organizações e Grupos;
- **demais usuários:** acessam só as suas organizações ativas, sempre com um grupo, que vale em todas as organizações dele.
  Sem organização ativa, não entram no painel;
- **Usuários:**
  - a lista mostra os usuários da organização atual;
  - criar com um e-mail existente vincula esse usuário à organização;
  - quem não é administrador não altera um usuário que está em outras organizações;
  - deletar remove o usuário da organização e só o exclui quando ele não tem mais nenhuma organização;
- **models de pacote** que pertencem a uma organização:
  - recebem a coluna `organization_id` (`foreignId('organization_id')->constrained('organizations')->cascadeOnDelete()`) e o trait
    `Agenciafmd\Admix\Traits\BelongsToOrganization`;
  - o trait cria a relação `organization()`, filtra as consultas pela organização atual (`Filament::getTenant()`) e preenche o
    `organization_id` ao criar;
  - fora do painel (jobs, exports, rotas públicas), defina a organização com `Filament::setTenant($organization)` antes das consultas;
- **slug da organização:** também é o subdomínio dela, então só aceita minúsculas, números e hífen, e não pode usar os
  nomes de `filament-admix.tenancy.reserved_slugs` (`Organization::reservedSlugs()`);
- **host do painel:** `filament-admix.domain` (env `ADMIX_DOMAIN`) restringe o painel a um host; vazio, ele responde
  em qualquer host;
- **Resource sem organização** (dado global): declare `protected static bool $isScopedToTenant = false;`;
- **regras `unique`/`exists`:** ignoram os escopos do Eloquent. Num model com organização, use `scopedUnique()` /
  `scopedExists()` do Filament;
- a `ResourcePolicy` também confere a organização: quem não é administrador só acessa registros com `organization_id` de uma
  organização sua, mesmo fora do escopo do painel (callbacks, jobs);
- **exportações** rodam num job, sem a organização atual: filtre a organização explicitamente no `modifyQuery()` do Exporter;
- **rotas públicas** não têm organização atual: grave o `organization_id` a partir do registro de origem (ex.: o lead herda a
  organização da página);
- **testes com a tenancy ligada:** a config precisa valer antes do boot (as rotas mudam). Use o trait
  `Agenciafmd\Admix\Testing\WithTenancy` no teste (`pest()->use(WithTenancy::class)`).

## Policy própria

Se o pacote precisar de uma regra que não cabe nas abilities (ex.: só o autor edita), crie a Policy e registre com
`Gate::policy()` no ServiceProvider do pacote. O admix **não** sobrescreve policies existentes — nesse caso a Policy do
pacote é responsável por todas as checagens (inclusive administrador e `hasPermission()`), então prefira as abilities
extras sempre que possível.

## Testes

- os testes ficam em `/tests/Feature` do próprio pacote, com namespace e `uses(TestCase::class, RefreshDatabase::class)`,
  e dependem da suíte `Packages` no `phpunit.xml` (veja a skill `creating-filament-admix-package`)
- autentique no guard `admix-web`: `actingAs($user, 'admix-web')`. Não chame `Filament::setCurrentPanel('admix')`: o
  painel admix é o `->default()`
- recarregue o usuário criado pela factory (`->fresh()`): o strict mode lança `MissingAttributeException` para colunas
  não preenchidas (ex.: `avatar`) ao renderizar o painel
- crie os registros pela classe da factory (`RoleFactory::new()`, `UserFactory::new()`), porque o Larastan não resolve
  o `#[UseFactory]`
- use os states da `RoleFactory`: `->withPermissions([...])` e `->inactive()`; sem `role_id` o usuário é administrador

@boostsnippet('Example of a restricted user test', 'php')
it('grants only the abilities checked in the role', function (): void {
    $role = RoleFactory::new()
        ->withPermissions([
            PermissionRegistry::permissionKey(ArticleResource::class, 'view'),
        ])
        ->create();
    $user = UserFactory::new()
        ->create(['role_id' => $role->getKey()])
        ->fresh();

    actingAs($user, 'admix-web');

    get(ArticleResource::getUrl('index'))->assertOk();
    get(ArticleResource::getUrl('create'))->assertForbidden();

    Livewire::test(ListArticles::class)
        ->assertActionHidden(CreateAction::class);
});
@endboostsnippet
