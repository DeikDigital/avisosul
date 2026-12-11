import UIKit
import UserNotifications

/// Aviso Sul para iPhone: abre la app web (avisosul.com/app) y le suma lo nativo que la web no tiene dentro de una app:
/// notificaciones de Apple (APNs) con la app cerrada, número en el ícono, pantalla sin conexión y enlaces externos en Safari.
@main
class AppDelegate: UIResponder, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    var window: UIWindow?
    let web = WebViewController()

    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?) -> Bool {
        UNUserNotificationCenter.current().delegate = self
        // Si ya dio permiso antes, se renueva el token en cada arranque (Apple puede cambiarlo).
        UNUserNotificationCenter.current().getNotificationSettings { s in
            if s.authorizationStatus == .authorized || s.authorizationStatus == .provisional {
                DispatchQueue.main.async { application.registerForRemoteNotifications() }
            }
        }
        if let n = launchOptions?[.remoteNotification] as? [AnyHashable: Any] { web.pendingURL = Self.url(from: n, action: nil) }
        window = UIWindow(frame: UIScreen.main.bounds)
        window?.rootViewController = web
        window?.makeKeyAndVisible()
        return true
    }

    func applicationDidBecomeActive(_ application: UIApplication) {
        if #available(iOS 16.0, *) { UNUserNotificationCenter.current().setBadgeCount(0) } else { application.applicationIconBadgeNumber = 0 }
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        let tok = deviceToken.map { String(format: "%02x", $0) }.joined()
        UserDefaults.standard.set(tok, forKey: "apns")
        web.tokenListo(tok)
    }

    func application(_ application: UIApplication, didFailToRegisterForRemoteNotificationsWithError error: Error) {
        NSLog("APNs: no se pudo registrar: \(error.localizedDescription)")
    }

    // Con la app abierta, el aviso igual se muestra arriba.
    func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification,
                                withCompletionHandler completionHandler: @escaping (UNNotificationPresentationOptions) -> Void) {
        if #available(iOS 14.0, *) { completionHandler([.banner, .list, .sound]) } else { completionHandler([.alert, .sound]) }
    }

    // Al tocar el aviso se abre la página que trae (por ejemplo, la ciudad del aviso).
    func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse,
                                withCompletionHandler completionHandler: @escaping () -> Void) {
        if let u = Self.url(from: response.notification.request.content.userInfo, action: response.actionIdentifier) { web.abrir(u) }
        completionHandler()
    }

    static func url(from info: [AnyHashable: Any], action: String?) -> URL? {
        var path = info["url"] as? String ?? "/app/"
        if action == "premium", let p = info["premium"] as? String { path = p }
        return URL(string: path, relativeTo: WebViewController.base)?.absoluteURL
    }
}
