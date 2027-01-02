import CoreImage.CIFilterBuiltins
import PassKit
import SwiftUI

/* Design « Cash » de Fidelo (src/theme/theme.ts) : fond noir, vert vif, Outfit. */
enum FideloTheme {
  static let vert = Color(fideloHex: "#00d64f")
  static let surface = Color(fideloHex: "#1b1b1b")
  static let trait = Color(fideloHex: "#2a2a2a")
  static let doux = Color(fideloHex: "#a3a3a3")
  static let alerte = Color(fideloHex: "#ff5a4f")
}
extension Color {
  init(fideloHex h: String) {
    let n = UInt64(h.trimmingCharacters(in: CharacterSet(charactersIn: "#")), radix: 16) ?? 0
    self.init(.sRGB, red: Double(n >> 16 & 255) / 255, green: Double(n >> 8 & 255) / 255, blue: Double(n & 255) / 255)
  }
}
extension Font {
  static func outfit(_ t: CGFloat, _ gras: String = "Regular", _ style: Font.TextStyle = .body) -> Font {
    .custom("Outfit-" + gras, size: t, relativeTo: style)
  }
}

/* ---------- l'espace client ---------- */
struct FideloEspaceClient: View {
  @ObservedObject var modele: FideloModele
  var fermer: (() -> Void)?
  @Environment(\.scenePhase) private var phase

  var body: some View {
    ZStack(alignment: .topTrailing) {
      Color.black.ignoresSafeArea()
      contenu.frame(maxWidth: .infinity, maxHeight: .infinity)
      if let fermer {
        Button(action: fermer) {
          Image(systemName: "xmark").font(.system(size: 15, weight: .bold)).foregroundColor(.white)
            .frame(width: 44, height: 44).background(Circle().fill(.black.opacity(0.55)))
        }
        .accessibilityLabel("Fermer").padding(.trailing, 14).padding(.top, 6)
      }
    }
    .preferredColorScheme(.dark)
    .tint(FideloTheme.vert)
    .buttonStyle(FideloAppui())
    .sheet(item: $modele.pass) { p in
      FideloAjoutWallet(pass: p.pass) { modele.walletFerme(p.pass) }.ignoresSafeArea()
    }
    .onChange(of: phase) { p in if p == .active { modele.actualiser() } }
  }

  @ViewBuilder private var contenu: some View {
    switch modele.etat {
    case .attente:
      FideloMessage(icone: "wave.3.right", titre: "Approchez votre iPhone", texte: "Posez le haut de votre iPhone sur le badge Fidelo du commerce. Votre carte de fidélité s’ouvre toute seule.")
    case .chargement:
      ProgressView().controlSize(.large).tint(FideloTheme.vert).accessibilityLabel("Ouverture de votre carte")
    case .inscription(let shop, let tap):
      // sans page d'avis Google, il n'y a rien à choisir : le formulaire directement
      if modele.formulaire || shop.avis.isEmpty { FideloInscription(modele: modele, shop: shop, tap: tap) }
      else { FideloChoix(modele: modele, shop: shop, tap: tap) }
    case .creation(let shop):
      FideloCreation(shop: shop)
    case .carte(let c):
      FideloEcranCarte(modele: modele, carte: c)
    case .cartes(let l):
      FideloListe(modele: modele, cartes: l)
    case .info(let titre, let texte):
      FideloMessage(icone: "exclamationmark.circle", titre: titre, texte: texte)
    case .horsLigne:
      FideloMessage(icone: "wifi.slash", titre: "Pas de connexion", texte: "Vérifiez votre réseau, puis réessayez.", bouton: ("Réessayer", modele.reessayer))
    }
  }
}

/* ---------- en-tête du commerce ---------- */
private struct FideloEntete: View {
  let shop: FideloCommerce
  let titre: String
  var body: some View {
    VStack(spacing: 0) {
      // la photo est posée SUR un cadre : directement, elle élargirait tout l'écran
      Color.clear.frame(maxWidth: .infinity).frame(height: 195).overlay {
        AsyncImage(url: URL(string: shop.photo)) { i in i.resizable().scaledToFill() } placeholder: {
          LinearGradient(colors: [Color(fideloHex: shop.c1), Color(fideloHex: shop.c2)], startPoint: .topLeading, endPoint: .bottomTrailing)
        }
      }
      .clipped()
      .overlay(LinearGradient(colors: [.clear, .black], startPoint: .center, endPoint: .bottom))
      .padding(.horizontal, -22)            // bord à bord, malgré la marge de l'écran
      .accessibilityHidden(true)
      AsyncImage(url: URL(string: shop.logo)) { i in i.resizable().scaledToFit() } placeholder: { Circle().fill(FideloTheme.surface) }
        .frame(width: 84, height: 84).clipShape(Circle()).background(Circle().fill(.black).padding(-5))
        .padding(.top, -46).accessibilityHidden(true)
      Text(shop.nom).font(.outfit(17, "SemiBold", .headline)).foregroundColor(FideloTheme.doux).padding(.top, 10)
      Text(titre).font(.outfit(31, "Bold", .title)).tracking(-0.6).foregroundColor(.white)
        .lineLimit(1).minimumScaleFactor(0.55).padding(.top, 3)          // « Jean-Baptiste » reste entier
        .accessibilityAddTraits(.isHeader)
    }
  }
}

/* ---------- nouveau client : le tableau des deux propositions ----------
   La carte ou un avis, sans lien entre les deux (règles Google : jamais de
   cadeau contre un avis). */
private struct FideloChoix: View {
  @ObservedObject var modele: FideloModele
  let shop: FideloCommerce
  let tap: String
  @State private var monte = false
  @Environment(\.openURL) private var openURL
  @Environment(\.accessibilityReduceMotion) private var calme

  private var promesse: String {
    if !tap.isEmpty { return "Votre premier point est ajouté dès maintenant" }
    if shop.bonus > 0 { return "\(shop.bonus) point\(shop.bonus > 1 ? "s" : "") offert\(shop.bonus > 1 ? "s" : "") dès maintenant" }
    if let c = shop.cadeaux.first { return "\(c.pts) points : \(c.t)" }
    return "Un point à chaque passage"
  }

  var body: some View {
    ZStack(alignment: .bottom) {
      Color.clear.overlay {
        AsyncImage(url: URL(string: shop.photo)) { i in i.resizable().scaledToFill() } placeholder: {
          LinearGradient(colors: [Color(fideloHex: shop.c1), Color(fideloHex: shop.c2)], startPoint: .topLeading, endPoint: .bottomTrailing)
        }
      }
      // la photo est un bandeau : en plein écran elle serait grossière, le flou est voulu
      .scaleEffect(1.12).blur(radius: 14).clipped().overlay(Color.black.opacity(0.3)).ignoresSafeArea().accessibilityHidden(true)
      // très grands caractères : le tableau défile au lieu de déborder
      ViewThatFits(in: .vertical) {
        tableau
        ScrollView { tableau }
      }
      .offset(y: monte || calme ? 0 : 520)
    }
    .onAppear { withAnimation(.spring(response: 0.5, dampingFraction: 0.86)) { monte = true } }
  }

  private var tableau: some View {
    VStack(spacing: 0) {
      AsyncImage(url: URL(string: shop.logo)) { i in i.resizable().scaledToFit() } placeholder: { Circle().fill(FideloTheme.surface) }
        .frame(width: 84, height: 84).clipShape(Circle()).background(Circle().fill(Color(fideloHex: "#111111")).padding(-5))
        .padding(.top, -42).accessibilityHidden(true)
      Text(shop.nom).font(.outfit(17, "SemiBold", .headline)).foregroundColor(FideloTheme.doux)
        .multilineTextAlignment(.center).padding(.top, 10)
      Text("Bienvenue").font(.outfit(31, "Bold", .title)).tracking(-0.6).foregroundColor(.white)
        .padding(.top, 2).accessibilityAddTraits(.isHeader)
      VStack(spacing: 12) {
        choix("wallet.pass.fill", "Ajouter ma carte", promesse, plein: true) {
          withAnimation(.easeInOut(duration: 0.3)) { modele.formulaire = true }
        }
        choix("star.fill", "Laisser un avis Google", "Racontez votre passage ici", plein: false) {
          guard let u = URL(string: shop.avis) else { return }
          modele.avis(shop); openURL(u)
        }
      }
      .padding(.top, 20)
    }
    .padding(.horizontal, 20).padding(.bottom, 18).frame(maxWidth: .infinity)
    .background(alignment: .top) {
      UnevenRoundedRectangle(cornerRadii: .init(topLeading: 30, topTrailing: 30), style: .continuous)
        .fill(Color(fideloHex: "#111111")).ignoresSafeArea(edges: .bottom)
    }
    .padding(.top, 48)                     // place du logo, qui dépasse du tableau
  }

  private func choix(_ icone: String, _ t: String, _ sous: String, plein: Bool, _ a: @escaping () -> Void) -> some View {
    Button(action: a) {
      HStack(spacing: 14) {
        Image(systemName: icone).font(.system(size: 22, weight: .semibold)).frame(width: 30)
          .foregroundColor(plein ? .black : Color(fideloHex: "#fbbc04"))
        VStack(alignment: .leading, spacing: 2) {
          Text(t).font(.outfit(18, "SemiBold", .headline)).foregroundColor(plein ? .black : .white)
          Text(sous).font(.outfit(14, "Regular", .subheadline)).foregroundColor(plein ? .black.opacity(0.75) : FideloTheme.doux)
        }
        .multilineTextAlignment(.leading)
        Spacer(minLength: 8)
        Image(systemName: plein ? "chevron.right" : "arrow.up.right").font(.system(size: 14, weight: .bold))
          .foregroundColor(plein ? .black : FideloTheme.doux)
      }
      .padding(.horizontal, 18).padding(.vertical, 15).frame(maxWidth: .infinity, minHeight: 74)
      .background(RoundedRectangle(cornerRadius: 22, style: .continuous).fill(plein ? FideloTheme.vert : Color(fideloHex: "#242424")))
    }
    .accessibilityElement(children: .combine).accessibilityAddTraits(.isButton)
  }
}

/* ---------- nouveau client : le formulaire ---------- */
private struct FideloInscription: View {
  @ObservedObject var modele: FideloModele
  let shop: FideloCommerce
  let tap: String
  /* gardés si l'inscription échoue (réseau) : le client ne retape rien */
  @AppStorage("fidelo.prenom") private var prenom = ""
  @AppStorage("fidelo.nom") private var nom = ""
  @AppStorage("fidelo.tel") private var tel = ""
  @FocusState private var champ: Int?

  private var pret: Bool { !prenom.trimmingCharacters(in: .whitespaces).isEmpty }
  private var offre: String {
    if !tap.isEmpty { return shop.bonus > 0 ? "Votre premier point et \(shop.bonus) offert\(shop.bonus > 1 ? "s" : "") dès maintenant" : "Votre premier point est ajouté dès maintenant" }
    return shop.bonus > 0 ? "\(shop.bonus) point\(shop.bonus > 1 ? "s" : "") offert\(shop.bonus > 1 ? "s" : "") dès maintenant" : ""
  }

  var body: some View {
    ScrollView {
      VStack(spacing: 0) {
        FideloEntete(shop: shop, titre: "Votre carte de fidélité")
        if let c = shop.cadeaux.first {
          Text("\(c.pts) points : \(c.t)").font(.outfit(16)).foregroundColor(FideloTheme.doux)
            .multilineTextAlignment(.center).padding(.top, 8).padding(.horizontal, 24)
        }
        if !offre.isEmpty {
          Label(offre, systemImage: "star.fill").font(.outfit(15, "SemiBold")).foregroundColor(FideloTheme.vert).padding(.top, 14)
        }
        VStack(spacing: 10) {
          saisie("Prénom", $prenom, 1, .givenName)
          saisie("Nom", $nom, 2, .familyName)
          saisie("Téléphone (retrouve votre carte)", $tel, 3, .telephoneNumber).keyboardType(.phonePad)
        }
        .padding(.top, 22)
        if !modele.erreur.isEmpty {
          Text(modele.erreur).font(.outfit(15)).foregroundColor(FideloTheme.alerte).frame(maxWidth: .infinity, alignment: .leading).padding(.top, 12)
        }
        FideloBouton("Créer ma carte", actif: pret, envoyer).padding(.top, 18)
        Text("Déjà une carte ici ? Écrivez le même nom et le même téléphone : vous la retrouvez avec vos points.")
          .font(.outfit(14)).foregroundColor(FideloTheme.doux).multilineTextAlignment(.center).padding(.top, 16)
        Text("\(shop.nom) garde votre prénom, votre nom et votre téléphone pour gérer votre fidélité. Aucune publicité, aucune revente. [Confidentialité](https://fidelo.site/confidentialite.php)")
          .font(.outfit(12.5, "Regular", .footnote)).foregroundColor(FideloTheme.doux).multilineTextAlignment(.center).padding(.top, 12).padding(.bottom, 30)
      }
      .padding(.horizontal, 22)
    }
    .scrollDismissesKeyboard(.interactively)
    .ignoresSafeArea(edges: .top)
  }

  private func envoyer() {
    champ = nil
    modele.inscrire(shop, tap: tap, prenom: prenom, nom: nom, tel: tel)
  }

  private func saisie(_ nomChamp: String, _ v: Binding<String>, _ n: Int, _ type: UITextContentType) -> some View {
    TextField("", text: v, prompt: Text(nomChamp).foregroundColor(Color(fideloHex: "#8a8a8a")))
      .font(.outfit(17)).foregroundColor(.white).textContentType(type).autocorrectionDisabled()
      .focused($champ, equals: n).submitLabel(n < 3 ? .next : .done)
      .onSubmit { champ = n < 3 ? n + 1 : nil }
      .padding(.horizontal, 18).frame(minHeight: 56)
      .background(RoundedRectangle(cornerRadius: 16).fill(FideloTheme.surface))
      .overlay(RoundedRectangle(cornerRadius: 16).stroke(champ == n ? FideloTheme.vert : .clear, lineWidth: 1.5))
      .accessibilityLabel(nomChamp)
  }
}

/* ---------- la carte se fabrique ----------
   Une carte vide glisse hors d'une fente, puis ses ronds s'allument un à un. */
private struct FideloCreation: View {
  let shop: FideloCommerce
  @State private var sortie = false
  @State private var allumes = 0
  @Environment(\.accessibilityReduceMotion) private var calme

  var body: some View {
    VStack(spacing: 30) {
      VStack(spacing: 0) {
        Capsule().fill(FideloTheme.trait).frame(width: 300, height: 8).zIndex(1)
        RoundedRectangle(cornerRadius: 22)
          .fill(LinearGradient(colors: [Color(fideloHex: shop.c1), Color(fideloHex: shop.c2)], startPoint: .topLeading, endPoint: .bottomTrailing))
          .frame(width: 272, height: 168)
          .overlay(alignment: .topLeading) { Text(shop.nom).font(.outfit(17, "SemiBold")).foregroundColor(.white).lineLimit(1).padding(20) }
          .overlay(alignment: .bottom) {
            HStack(spacing: 8) {
              ForEach(0..<8, id: \.self) { i in
                Circle().fill(i < allumes ? .white : .white.opacity(0.22)).frame(width: 18, height: 18).scaleEffect(i < allumes ? 1 : 0.8)
              }
            }
            .padding(.bottom, 24)
          }
          .offset(y: sortie || calme ? -4 : -172)
          .frame(height: 168, alignment: .top).clipped()
      }
      Text("Votre carte arrive").font(.outfit(26, "Bold", .title2)).foregroundColor(.white)
    }
    .accessibilityElement(children: .ignore).accessibilityLabel("Création de votre carte en cours")
    .task {
      withAnimation(.easeOut(duration: 0.7)) { sortie = true }
      try? await Task.sleep(nanoseconds: 500_000_000)
      while !Task.isCancelled {
        for i in 1...8 {
          withAnimation(.spring(response: 0.25, dampingFraction: 0.6)) { allumes = i }
          try? await Task.sleep(nanoseconds: 120_000_000)
          if Task.isCancelled { return }
        }
        try? await Task.sleep(nanoseconds: 350_000_000)
        withAnimation { allumes = 0 }
      }
    }
  }
}

/* ---------- la carte du client ---------- */
private struct FideloEcranCarte: View {
  @ObservedObject var modele: FideloModele
  let carte: FideloCarte
  @State private var montreQR = false
  @Environment(\.openURL) private var openURL

  private var prenom: String { String(carte.client.nom.split(separator: " ").first ?? "") }
  private var titre: String { modele.point ? "+1 point\(prenom.isEmpty ? "" : ", \(prenom)")" : "Bonjour\(prenom.isEmpty ? "" : " \(prenom)")" }

  var body: some View {
    ScrollView {
      VStack(spacing: 0) {
        FideloEntete(shop: carte.shop, titre: titre)
        if !modele.note.isEmpty {
          Text(modele.note).font(.outfit(15)).foregroundColor(.white).multilineTextAlignment(.center)
            .padding(14).frame(maxWidth: .infinity).background(RoundedRectangle(cornerRadius: 16).fill(FideloTheme.surface)).padding(.top, 16)
        }
        FideloCarteVue(carte: carte).padding(.top, 20)
        if !carte.wallet.isEmpty && !modele.dansWallet.contains(carte.client.carte) {
          FideloBoutonWallet { modele.ajouterAuWallet(carte) }.frame(height: 54).opacity(modele.walletOccupe ? 0.4 : 1).padding(.top, 18)
        } else if modele.dansWallet.contains(carte.client.carte) {
          Label("Dans votre Wallet", systemImage: "checkmark.circle.fill").font(.outfit(15, "SemiBold")).foregroundColor(FideloTheme.vert).padding(.top, 18)
        }
        FideloBouton(montreQR ? "Masquer mon QR code" : "Montrer mon QR code", secondaire: true) { withAnimation(.spring(response: 0.4, dampingFraction: 0.85)) { montreQR.toggle() } }
          .padding(.top, 12)
        if montreQR { FideloQR(texte: carte.client.qr).padding(.top, 14).transition(.opacity.combined(with: .scale(scale: 0.94))) }
        if !carte.client.message.isEmpty {
          VStack(alignment: .leading, spacing: 4) {
            Text("Message de \(carte.shop.nom)").font(.outfit(14, "SemiBold")).foregroundColor(FideloTheme.doux)
            Text(carte.client.message).font(.outfit(16)).foregroundColor(.white)
          }
          .padding(16).frame(maxWidth: .infinity, alignment: .leading).background(RoundedRectangle(cornerRadius: 16).fill(FideloTheme.surface)).padding(.top, 12)
        }
        VStack(spacing: 0) {
          if let u = URL(string: carte.shop.menu) { ligne("book", "Voir le menu") { openURL(u) } }
          if let u = URL(string: carte.shop.avis) { ligne("star", "Donner un avis Google") { modele.avis(carte); openURL(u) } }
        }
        .padding(.top, 14)
        if carte.shop.cadeaux.count > 1 {
          VStack(alignment: .leading, spacing: 12) {
            Text("Vos cadeaux").font(.outfit(20, "Bold", .title3)).foregroundColor(.white).accessibilityAddTraits(.isHeader)
            ForEach(carte.shop.cadeaux, id: \.self) { c in
              HStack(alignment: .firstTextBaseline) {
                Text(c.t).foregroundColor(.white)
                Spacer(minLength: 12)
                Text(c.pts <= carte.client.points ? "Disponible" : "\(c.pts) points").foregroundColor(c.pts <= carte.client.points ? FideloTheme.vert : FideloTheme.doux)
              }
              .font(.outfit(16)).accessibilityElement(children: .combine)
            }
          }
          .frame(maxWidth: .infinity, alignment: .leading).padding(.top, 20)
        }
      }
      .padding(.horizontal, 22).padding(.bottom, 36)
    }
    .ignoresSafeArea(edges: .top)
  }

  private func ligne(_ icone: String, _ t: String, _ a: @escaping () -> Void) -> some View {
    Button(action: a) {
      HStack(spacing: 14) {
        Image(systemName: icone).frame(width: 24)
        Text(t).font(.outfit(17, "Medium"))
        Spacer()
        Image(systemName: "arrow.up.right").font(.system(size: 14, weight: .semibold)).foregroundColor(FideloTheme.doux)
      }
      .foregroundColor(.white).frame(minHeight: 52).contentShape(Rectangle())
    }
    .overlay(alignment: .bottom) { Rectangle().fill(FideloTheme.surface).frame(height: 1) }
  }
}

private struct FideloCarteVue: View {
  let carte: FideloCarte
  private var phrase: String {
    if let d = carte.disponible, carte.prochain == nil { return "\(d.t) : à demander en caisse" }
    guard let p = carte.prochain else { return "Montrez votre carte à chaque passage" }
    let n = p.pts - carte.client.points
    return "Encore \(n) point\(n > 1 ? "s" : "") : \(p.t)"
  }
  var body: some View {
    let but = carte.prochain?.pts ?? 0
    VStack(alignment: .leading, spacing: 0) {
      HStack(alignment: .top) {
        Text(carte.client.nom).font(.outfit(17, "SemiBold")).lineLimit(1)
        Spacer()
        if carte.disponible != nil { Text("Cadeau prêt").font(.outfit(13, "Bold")).foregroundColor(.black).padding(.horizontal, 10).padding(.vertical, 5).background(Capsule().fill(FideloTheme.vert)) }
      }
      HStack(alignment: .firstTextBaseline, spacing: 6) {
        Text("\(carte.client.points)").font(.outfit(64, "Bold", .largeTitle)).tracking(-3)
        Text(but > 0 ? "/ \(but) points" : "points").font(.outfit(17, "Medium")).opacity(0.85)
      }
      .padding(.top, 6)
      if but > 0 && but <= 12 {
        HStack(spacing: 7) {
          ForEach(0..<but, id: \.self) { i in Circle().fill(i < carte.client.points ? .white : .white.opacity(0.22)).frame(maxWidth: 24).aspectRatio(1, contentMode: .fit) }
        }
        .padding(.top, 8)
      } else if but > 12 {
        ProgressView(value: Double(min(carte.client.points, but)), total: Double(but)).tint(.white).padding(.top, 12)
      }
      Text(phrase).font(.outfit(15, "Medium")).padding(.top, 14)
    }
    .foregroundColor(.white).padding(20).frame(maxWidth: .infinity, alignment: .leading)
    .background(RoundedRectangle(cornerRadius: 24).fill(LinearGradient(colors: [Color(fideloHex: carte.shop.c1), Color(fideloHex: carte.shop.c2)], startPoint: .topLeading, endPoint: .bottomTrailing))
      .overlay(RoundedRectangle(cornerRadius: 24).fill(.black.opacity(0.22))))      // texte blanc lisible même sur une couleur claire
    .accessibilityElement(children: .ignore)
    .accessibilityLabel("Carte de \(carte.client.nom), \(carte.client.points) point\(carte.client.points > 1 ? "s" : ""). \(phrase)")
  }
}

private struct FideloQR: View {
  let texte: String
  private var image: UIImage? {
    let f = CIFilter.qrCodeGenerator()
    f.message = Data(texte.utf8); f.correctionLevel = "M"
    guard let o = f.outputImage?.transformed(by: CGAffineTransform(scaleX: 12, y: 12)), let c = CIContext().createCGImage(o, from: o.extent) else { return nil }
    return UIImage(cgImage: c)
  }
  var body: some View {
    VStack(spacing: 10) {
      if let image { Image(uiImage: image).interpolation(.none).resizable().scaledToFit().frame(width: 210, height: 210).accessibilityLabel("QR code de votre carte") }
      Text("À présenter en caisse").font(.outfit(15, "SemiBold")).foregroundColor(.black)
    }
    .padding(20).frame(maxWidth: .infinity).background(RoundedRectangle(cornerRadius: 24).fill(.white))
  }
}

/* ---------- plusieurs cartes ---------- */
private struct FideloListe: View {
  @ObservedObject var modele: FideloModele
  let cartes: [FideloCarte]
  var body: some View {
    ScrollView {
      VStack(alignment: .leading, spacing: 12) {
        Text("Vos cartes").font(.outfit(34, "Bold", .largeTitle)).tracking(-0.6).foregroundColor(.white).padding(.top, 56).padding(.bottom, 8).accessibilityAddTraits(.isHeader)
        ForEach(cartes) { c in
          Button { modele.montrer(c) } label: {
            HStack(spacing: 14) {
              AsyncImage(url: URL(string: c.shop.logo)) { i in i.resizable().scaledToFit() } placeholder: { Circle().fill(FideloTheme.trait) }.frame(width: 48, height: 48).clipShape(Circle())
              Text(c.shop.nom).font(.outfit(18, "SemiBold")).foregroundColor(.white).multilineTextAlignment(.leading)
              Spacer()
              Text("\(c.client.points)").font(.outfit(26, "Bold")).foregroundColor(FideloTheme.vert)
            }
            .padding(16).background(RoundedRectangle(cornerRadius: 20).fill(FideloTheme.surface))
          }
          .accessibilityLabel("\(c.shop.nom), \(c.client.points) points")
        }
      }
      .padding(.horizontal, 22).padding(.bottom, 30)
    }
  }
}

/* ---------- petits éléments ---------- */
private struct FideloAppui: ButtonStyle {
  func makeBody(configuration: Configuration) -> some View {
    configuration.label.opacity(configuration.isPressed ? 0.7 : 1)
      .scaleEffect(configuration.isPressed ? 0.98 : 1).animation(.easeOut(duration: 0.15), value: configuration.isPressed)
  }
}

private struct FideloMessage: View {
  let icone, titre, texte: String
  var bouton: (String, () -> Void)?
  var body: some View {
    VStack(spacing: 14) {
      Image(systemName: icone).font(.system(size: 50, weight: .semibold)).foregroundColor(FideloTheme.vert).accessibilityHidden(true)
      Text(titre).font(.outfit(30, "Bold", .title)).tracking(-0.6).foregroundColor(.white).multilineTextAlignment(.center).accessibilityAddTraits(.isHeader)
      Text(texte).font(.outfit(17)).foregroundColor(FideloTheme.doux).multilineTextAlignment(.center)
      if let bouton { FideloBouton(bouton.0, bouton.1).padding(.top, 10) }
    }
    .padding(.horizontal, 32)
  }
}

private struct FideloBouton: View {
  let titre: String
  var actif = true
  var secondaire = false
  let action: () -> Void
  init(_ t: String, actif: Bool = true, secondaire: Bool = false, _ a: @escaping () -> Void) { titre = t; self.actif = actif; self.secondaire = secondaire; action = a }
  var body: some View {
    Button(action: action) {
      Text(titre).font(.outfit(18, "SemiBold", .headline)).foregroundColor(secondaire ? .white : .black)
        .frame(maxWidth: .infinity, minHeight: 56).background(Capsule().fill(secondaire ? FideloTheme.surface : FideloTheme.vert))
    }
    .disabled(!actif).opacity(actif ? 1 : 0.4)
  }
}
