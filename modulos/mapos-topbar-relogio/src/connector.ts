/**
 * Relógio & Previsão do Tempo — Barra Superior MapOS (mapos-topbar-relogio)
 * A versão é MODULE_VERSION abaixo, sempre igual à do manifesto
 * (mapos-module.json) — tests/ do Core confere a igualdade.
 * License: MIT
 * Auto-generated GitHub-ready MapOS APIv2 + MySQLi module scaffold.
 */

/** Versão do módulo — fonte: mapos-module.json (manter igual). */
export const MODULE_VERSION = '1.0.1';

export interface MaposApiV2Context {
  baseUrl: string;
  jwtToken: string;
  config: Record<string, string | number | boolean>;
  auditLog: (level: 'INFO' | 'SUCCESS' | 'WARN' | 'ERROR', message: string) => Promise<void>;
}

export async function onAutoInstall(ctx: MaposApiV2Context): Promise<{ ok: boolean; installedAt: string }> {
  await ctx.auditLog('INFO', `Iniciando auto-instalação do módulo mapos-topbar-relogio v${MODULE_VERSION}`);
  const docsResponse = await fetch(`${ctx.baseUrl.replace(/\/$/, '')}/api/docs/openapi.json`);
  if (!docsResponse.ok) {
    throw new Error('Não foi possível validar o contrato OpenAPI da APIv2 do MapOS.');
  }
  await ctx.auditLog('SUCCESS', 'Módulo mapos-topbar-relogio validado e ativado via interface gráfica.');
  return { ok: true, installedAt: new Date().toISOString() };
}

export async function readMaposResources(ctx: MaposApiV2Context, resource: 'clientes' | 'os' | 'produtos' | 'servicos') {
  const res = await fetch(`${ctx.baseUrl.replace(/\/$/, '')}/api/v2/${resource}`, {
    headers: { Authorization: `Bearer ${ctx.jwtToken}`, Accept: 'application/json' },
  });
  return res.json();
}
