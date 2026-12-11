import UIKit
import WebKit
import UserNotifications

final class WebViewController: UIViewController, WKNavigationDelegate, WKUIDelegate, WKScriptMessageHandler {
    static let base = URL(string: "https://avisosul.com")!
    static let inicio = URL(string: "https://avisosul.com/app/?src=ios")!
    static let propios: Set<String> = ["avisosul.com", "www.avisosul.com", "hailahead.com", "www.hailahead.com"]
    static let fondo = UIColor(red: 0x14 / 255, green: 0x22 / 255, blue: 0x35 / 255, alpha: 1)

    private var web: WKWebView!
    private let sinRed = UIView()
    private var cargada = false
    var pendingURL: URL?

    override var preferredStatusBarStyle: UIStatusBarStyle { .lightContent }

    override func viewDidLoad() {
        super.viewDidLoad()
        view.backgroundColor = Self.fondo
        UNUserNotificationCenter.current().getNotificationSettings { s in
            let p: String
            switch s.authorizationStatus {
            case .authorized, .provisional, .ephemeral: p = "granted"
            case .denied: p = "denied"
            default: p = "default"
            }
            DispatchQueue.main.async { self.armar(permiso: p) }
        }
    }

    /// La web pregunta por Notification y window.__APNS: acá se los damos con el permiso y el token del iPhone.
    private func puente(permiso: String) -> String {
        let tok = UserDefaults.standard.string(forKey: "apns") ?? ""
        return """
        (function(){var h=window.webkit.messageHandlers.avisosul,w=[];
        function N(t,o){try{h.postMessage({t:'local',title:String(t||''),body:String((o&&o.body)||'')})}catch(e){}}
        N.permission='\(permiso)';
        N.requestPermission=function(cb){return new Promise(function(r){w.push(function(p){r(p);if(cb)cb(p)});h.postMessage({t:'permiso'})})};
        try{Object.defineProperty(window,'Notification',{value:N,configurable:true,writable:true})}catch(e){window.Notification=N}
        window.__permisoIOS=function(p){N.permission=p;w.splice(0).forEach(function(f){f(p)})};
        \(tok.isEmpty ? "" : "window.__APNS='\(tok)';")
        })();
        """
    }

    private func armar(permiso: String) {
        let cfg = WKWebViewConfiguration()
        cfg.applicationNameForUserAgent = "Mobile/15E148 AvisoSulIOS/1.0"
        cfg.allowsInlineMediaPlayback = true
        cfg.userContentController.add(self, name: "avisosul")
        cfg.userContentController.addUserScript(WKUserScript(source: puente(permiso: permiso), injectionTime: .atDocumentStart, forMainFrameOnly: true))
        web = WKWebView(frame: view.bounds, configuration: cfg)
        web.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        web.isOpaque = false
        web.backgroundColor = Self.fondo
        web.scrollView.backgroundColor = Self.fondo
        web.allowsBackForwardNavigationGestures = true
        web.navigationDelegate = self
        web.uiDelegate = self
        let rc = UIRefreshControl()
        rc.tintColor = .white
        rc.addTarget(self, action: #selector(recargar(_:)), for: .valueChanged)
        web.scrollView.refreshControl = rc
        view.addSubview(web)
        armarSinRed()
        web.load(URLRequest(url: pendingURL ?? Self.inicio))
        pendingURL = nil
    }

    private func armarSinRed() {
        sinRed.frame = view.bounds
        sinRed.autoresizingMask = [.flexibleWidth, .flexibleHeight]
        sinRed.backgroundColor = Self.fondo
        sinRed.isHidden = true
        let es = Locale.preferredLanguages.first?.hasPrefix("es") ?? false
        let t = UILabel()
        t.text = es ? "Sin conexión.\nRevisá tu internet y probá de nuevo." : "Sem conexão.\nVerifique sua internet e tente de novo."
        t.textColor = .white
        t.numberOfLines = 0
        t.textAlignment = .center
        t.font = .systemFont(ofSize: 18, weight: .semibold)
        let b = UIButton(type: .system)
        b.setTitle(es ? "Reintentar" : "Tentar de novo", for: .normal)
        b.titleLabel?.font = .systemFont(ofSize: 18, weight: .bold)
        b.setTitleColor(UIColor(red: 1, green: 0.7, blue: 0.22, alpha: 1), for: .normal)
        b.addTarget(self, action: #selector(reintentar), for: .touchUpInside)
        let s = UIStackView(arrangedSubviews: [t, b])
        s.axis = .vertical
        s.spacing = 20
        s.translatesAutoresizingMaskIntoConstraints = false
        sinRed.addSubview(s)
        NSLayoutConstraint.activate([
            s.centerXAnchor.constraint(equalTo: sinRed.centerXAnchor),
            s.centerYAnchor.constraint(equalTo: sinRed.centerYAnchor),
            s.leadingAnchor.constraint(greaterThanOrEqualTo: sinRed.leadingAnchor, constant: 32),
        ])
        view.addSubview(sinRed)
    }

    @objc private func recargar(_ rc: UIRefreshControl) { web.reload(); rc.endRefreshing() }
    @objc private func reintentar() { sinRed.isHidden = true; web.url == nil ? web.load(URLRequest(url: Self.inicio)) : web.reload() }

    func abrir(_ url: URL) {
        guard let web = web else { pendingURL = url; return }
        web.load(URLRequest(url: url))
    }

    func tokenListo(_ tok: String) {
        DispatchQueue.main.async {
            self.web?.evaluateJavaScript("window.__APNS='\(tok)';window.__apnsListo&&window.__apnsListo();", completionHandler: nil)
        }
    }

    // MARK: - mensajes de la web
    func userContentController(_ ucc: WKUserContentController, didReceive message: WKScriptMessage) {
        guard let d = message.body as? [String: Any], let t = d["t"] as? String else { return }
        switch t {
        case "permiso":
            UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .sound, .badge]) { ok, _ in
                DispatchQueue.main.async {
                    if ok { UIApplication.shared.registerForRemoteNotifications() }
                    self.web.evaluateJavaScript("window.__permisoIOS&&window.__permisoIOS('\(ok ? "granted" : "denied")')", completionHandler: nil)
                }
            }
        case "local":
            let c = UNMutableNotificationContent()
            c.title = d["title"] as? String ?? "Aviso Sul"
            c.body = d["body"] as? String ?? ""
            c.sound = .default
            UNUserNotificationCenter.current().add(UNNotificationRequest(identifier: UUID().uuidString, content: c, trigger: nil))
        default: break
        }
    }

    // MARK: - navegación: lo nuestro adentro, lo demás (WhatsApp, pagos, fuentes oficiales) en Safari o en su app
    private func esPropio(_ u: URL) -> Bool { Self.propios.contains(u.host?.lowercased() ?? "") }

    func webView(_ webView: WKWebView, decidePolicyFor action: WKNavigationAction, decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        guard let u = action.request.url else { decisionHandler(.allow); return }
        let s = u.scheme?.lowercased() ?? ""
        if s == "about" || s == "blob" || s == "data" { decisionHandler(.allow); return }
        if s != "http" && s != "https" { UIApplication.shared.open(u); decisionHandler(.cancel); return }
        if action.targetFrame?.isMainFrame == false || esPropio(u) { decisionHandler(.allow); return }
        if action.navigationType == .linkActivated || action.targetFrame == nil { UIApplication.shared.open(u); decisionHandler(.cancel); return }
        decisionHandler(.allow)
    }

    // target=_blank y window.open: lo nuestro en la misma vista, lo ajeno afuera
    func webView(_ webView: WKWebView, createWebViewWith configuration: WKWebViewConfiguration, for action: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        if let u = action.request.url { if esPropio(u) { webView.load(URLRequest(url: u)) } else { UIApplication.shared.open(u) } }
        return nil
    }

    func webView(_ webView: WKWebView, didFinish navigation: WKNavigation!) { cargada = true; sinRed.isHidden = true }
    func webView(_ webView: WKWebView, didFailProvisionalNavigation navigation: WKNavigation!, withError error: Error) { fallo(error) }
    func webView(_ webView: WKWebView, didFail navigation: WKNavigation!, withError error: Error) { fallo(error) }
    private func fallo(_ e: Error) {
        let c = (e as NSError).code
        if c == NSURLErrorCancelled || c == 102 { return }   // 102: la navegación se pasó a Safari o a otra app
        if !cargada || c == NSURLErrorNotConnectedToInternet { sinRed.isHidden = false }
    }
    func webViewWebContentProcessDidTerminate(_ webView: WKWebView) { webView.reload() }

    // alert/confirm/prompt de la web como ventanas del iPhone
    func webView(_ webView: WKWebView, runJavaScriptAlertPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
        let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "OK", style: .default) { _ in completionHandler() })
        present(a, animated: true)
    }
    func webView(_ webView: WKWebView, runJavaScriptConfirmPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        let a = UIAlertController(title: nil, message: message, preferredStyle: .alert)
        a.addAction(UIAlertAction(title: "Cancelar", style: .cancel) { _ in completionHandler(false) })
        a.addAction(UIAlertAction(title: "OK", style: .default) { _ in completionHandler(true) })
        present(a, animated: true)
    }
    func webView(_ webView: WKWebView, runJavaScriptTextInputPanelWithPrompt prompt: String, defaultText: String?, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (String?) -> Void) {
        let a = UIAlertController(title: nil, message: prompt, preferredStyle: .alert)
        a.addTextField { $0.text = defaultText }
        a.addAction(UIAlertAction(title: "Cancelar", style: .cancel) { _ in completionHandler(nil) })
        a.addAction(UIAlertAction(title: "OK", style: .default) { _ in completionHandler(a.textFields?.first?.text) })
        present(a, animated: true)
    }
}
