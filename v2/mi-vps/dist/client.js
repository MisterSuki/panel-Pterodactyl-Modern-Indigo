await Promise.all(["index.BeVvViub.css"].map(file => new Promise((resolve, reject) => {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = new URL(file, import.meta.url).href;
    link.onload = () => resolve();
    link.onerror = () => { link.remove(); reject(new Error('Unable to load extension stylesheet: ' + file)); };
    document.head.append(link);
})));
import{l as e,o as t}from"./chunk.api.Bc3PPf7b.js";import{t as n}from"./chunk.preload-helper.CwQZjUKM.js";import{definePterodactylExtension as r}from"@pterodactyl/sdk";import{useQuery as i}from"@tanstack/react-query";function a(){return i({queryKey:e.summary,queryFn:t,staleTime:5*6e4}).data?.visible??!1}var o=r({setup({screens:e}){e.register(`vps`,()=>n(()=>import(`./chunk.VpsList.BIxh_Ooi.js`),[],import.meta.url),{visible:a}),e.register(`vps-show`,()=>n(()=>import(`./chunk.VpsShow.DcssYe1P.js`),[],import.meta.url)),e.register(`vps-console`,()=>n(()=>import(`./chunk.VpsConsole.wQfiku0S.js`),[],import.meta.url)),e.register(`admin-proxmox`,()=>n(()=>import(`./chunk.Proxmox.BzIY70cR.js`),[],import.meta.url))}});export{o as default};
//# sourceMappingURL=client.js.map