import CoreText
import SwiftUI
import UIKit

/* Aperçu des écrans sans iPhone ni Xcode : les mêmes vues, compilées pour le Mac
   (Catalyst), photographiées une à une avec un faux commerce. Jamais livré. */
private func commerce(_ id: String, _ nom: String, _ img: String, _ c1: String, _ c2: String, _ cadeaux: String, bonus: Int = 0) -> String {
  "{\"id\":\"\(id)\",\"nom\":\"\(nom)\",\"type\":\"cafe\",\"logo\":\"https://fidelo.site/icon-512.png\",\"photo\":\"https://fidelo.site/media/\(img)\",\"c1\":\"\(c1)\",\"c2\":\"\(c2)\",\"cadeaux\":\(cadeaux),\"bonus\":\(bonus),\"s\":\"\(id)\",\"menu\":\"https://fidelo.site/menu.php?s=x\",\"avis\":\"https://example.com/avis\"}"
}
private func porteur(_ nom: String, _ pts: Int, _ msg: String = "") -> String {
  "{\"nom\":\"\(nom)\",\"points\":\(pts),\"visites\":\(pts),\"carte\":\"c\(pts)\(nom.count)\",\"qr\":\"FIDELO:essai\(pts)\",\"message\":\"\(msg)\"}"
}
private func lire<T: Decodable>(_ j: String) -> T { try! JSONDecoder().decode(T.self, from: Data(j.utf8)) }

final class Delegue: UIResponder, UIApplicationDelegate {}
final class Scene: UIResponder, UIWindowSceneDelegate {
  var window: UIWindow?
  func scene(_ scene: UIScene, willConnectTo s: UISceneSession, options: UIScene.ConnectionOptions) {
    guard let ws = scene as? UIWindowScene else { return }
    let cafe = commerce("s1", "Café des Arts", "wallet-cafe.jpg", "#3b2416", "#8a5a34", "[{\"pts\":8,\"t\":\"Un café offert\"},{\"pts\":15,\"t\":\"Un brunch offert\"}]", bonus: 1)
    let salon = commerce("s2", "L’Atelier du Cheveu Saint-Christophe", "wallet-salon.jpg", "#0f5132", "#00a63d", "[{\"pts\":10,\"t\":\"Une coupe offerte\"}]")
    let wallet = "\"wallet\":\"https://fidelo.site/x\""
    let c1: FideloCarte = lire("{\"shop\":\(cafe),\"client\":\(porteur("Yasmine Lefort", 5, "Ce vendredi, les pâtisseries sont à moitié prix.")),\(wallet)}")
    let c2: FideloCarte = lire("{\"shop\":\(salon),\"client\":\(porteur("Jean-Baptiste de La Rochefoucauld", 12)),\"wallet\":\"\"}")
    let etats: [(FideloModele.Etat, String, Bool, String, Bool)] = [
      (.inscription(c1.shop, tap: ""), "", false, "choix", false),     // « choix » : le tableau des deux propositions
      (.inscription(c1.shop, tap: "t"), "", false, "", false),
      (.inscription(c2.shop, tap: ""), "", false, "Ce numéro est déjà utilisé ici avec un autre nom. Écrivez le nom donné la première fois.", true),
      (.creation(c1.shop), "", false, "", false),
      (.carte(c1), "", true, "", false),
      (.carte(c2), "Point déjà ajouté aujourd’hui. À demain.", false, "", false),
      (.cartes([c1, c2]), "", false, "", false),
      (.inscription(c2.shop, tap: "t"), "", false, "choix", true),
    ]
    let w = UIWindow(windowScene: ws); window = w
    let taille = CGSize(width: 393, height: 852)
    Task { @MainActor in
      var vues: [UIImage] = []
      for (i, e) in etats.enumerated() {
        let m = FideloModele()
        m.etat = e.0; m.note = e.1; m.point = e.2; m.erreur = e.3 == "choix" ? "" : e.3; m.formulaire = e.3 != "choix"
        let h = UIHostingController(rootView: FideloEspaceClient(modele: m, fermer: i % 2 == 0 ? nil : {}).environment(\.dynamicTypeSize, e.4 ? .accessibility1 : .large))
        h.additionalSafeAreaInsets = UIEdgeInsets(top: 54, left: 0, bottom: 34, right: 0)
        w.rootViewController = h; w.makeKeyAndVisible(); w.frame = CGRect(origin: .zero, size: taille)
        h.view.frame = w.bounds
        try? await Task.sleep(nanoseconds: i == 3 ? 1_050_000_000 : 2_200_000_000)
        let f = UIGraphicsImageRendererFormat(); f.scale = 1.4
        vues.append(UIGraphicsImageRenderer(size: taille, format: f).image { _ in h.view.drawHierarchy(in: CGRect(origin: .zero, size: taille), afterScreenUpdates: true) })
      }
      let f = UIGraphicsImageRendererFormat(); f.scale = 1
      for p in 0..<2 {
        let img = UIGraphicsImageRenderer(size: CGSize(width: 4 * 550, height: 1193), format: f).image { _ in
          for k in 0..<4 { vues[p * 4 + k].draw(in: CGRect(x: k * 550, y: 0, width: 545, height: 1182)) }
        }
        try? img.pngData()?.write(to: URL(fileURLWithPath: CommandLine.arguments[1] + "/apercu\(p + 1).png"))
      }
      exit(0)
    }
  }
}

@main
enum Lanceur {
  static func main() {
    for f in (try? FileManager.default.contentsOfDirectory(atPath: CommandLine.arguments[1])) ?? [] where f.hasSuffix(".ttf") {
      CTFontManagerRegisterFontsForURL(URL(fileURLWithPath: CommandLine.arguments[1] + "/" + f) as CFURL, .process, nil)
    }
    UIApplicationMain(CommandLine.argc, CommandLine.unsafeArgv, nil, NSStringFromClass(Delegue.self))
  }
}
