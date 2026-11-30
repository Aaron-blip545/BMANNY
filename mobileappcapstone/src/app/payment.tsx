import React, { useEffect, useState } from 'react';
import { View, Text, StyleSheet, ScrollView, TouchableOpacity, Image, Alert, Modal } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router, useLocalSearchParams } from 'expo-router';
import * as ImagePicker from 'expo-image-picker';
import { useTheme } from '../contexts/ThemeContext';
import { getPaymentAccounts, submitBalancePayment, submitQuotationPayment } from '../services/api';

const HomeIcon = ({ colors }: { colors: any }) => (
  <Image source={require('@/assets/images/homepageicon/home.png')} style={styles.navIcon} tintColor={colors.text} />
);

const OrdersIcon = ({ colors }: { colors: any }) => (
  <Image source={require('@/assets/images/homepageicon/booking.png')} style={styles.navIcon} tintColor={colors.text} />
);

const MessagesIcon = ({ colors }: { colors: any }) => (
  <Image source={require('@/assets/images/homepageicon/messages.png')} style={styles.navIcon} tintColor={colors.text} />
);

const ProfileIcon = ({ colors }: { colors: any }) => (
  <Image source={require('@/assets/images/homepageicon/profile.png')} style={styles.navIcon} tintColor={colors.text} />
);

export default function PaymentScreen() {
  const { colors } = useTheme();
  const {
    quotationId,
    orderId,
    amount,
    paymentMethod,
    totalQuotation,
    remainingBalance,
    initialPaid,
    dueLabel,
    validUntil,
  } = useLocalSearchParams<{
    quotationId: string;
    orderId: string;
    amount: string;
    paymentMethod: string;
    totalQuotation?: string;
    remainingBalance?: string;
    initialPaid?: string;
    dueLabel?: string;
    validUntil?: string;
  }>();
  const [proofImage, setProofImage] = useState<string | null>(null);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [isUploading, setIsUploading] = useState(false);
  const [accounts, setAccounts] = useState<Array<{ bank: string; account_name: string; account_number: string }>>([]);

  const amountDueNow = parseFloat(amount) || 0;
  const totalContract = totalQuotation ? parseFloat(totalQuotation) : amountDueNow;
  const remainingBal = remainingBalance ? parseFloat(remainingBalance) : Math.max(0, totalContract - amountDueNow);
  const initialPaidAmt = initialPaid ? parseFloat(initialPaid) : Math.max(0, totalContract - amountDueNow);
  const formattedDeadline = validUntil
    ? (() => {
        const d = new Date(validUntil);
        return Number.isNaN(d.getTime())
          ? validUntil
          : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
      })()
    : null;
  const method = paymentMethod || 'bank_transfer';
  const bpi = accounts.find((account) => account.bank === 'BPI') ?? { bank: 'BPI', account_name: 'BMANNY', account_number: '2059422815' };
  const goTyme = accounts.find((account) => account.bank === 'GoTyme Bank') ?? { bank: 'GoTyme Bank', account_name: 'BMANNY', account_number: '010233551651' };

  useEffect(() => { getPaymentAccounts().then(setAccounts).catch(() => setAccounts([])); }, []);

  const handlePickImage = async () => {
    try {
      const result = await ImagePicker.launchImageLibraryAsync({
        mediaTypes: ['images'],
        // Payment proofs must retain their original dimensions and all transaction details.
        allowsEditing: false,
        quality: 1,
      });

      if (!result.canceled && result.assets && result.assets[0]) {
        setProofImage(result.assets[0].uri);
      }
    } catch (error) {
      Alert.alert('Error', 'Failed to pick image');
    }
  };

  const handleSubmit = async () => {
    if (method !== 'cod' && !proofImage) {
      Alert.alert('Error', 'Please upload a proof of payment image');
      return;
    }

    if (!orderId && !quotationId) {
      Alert.alert('Error', 'Missing payment reference. Please go back and try again.');
      return;
    }

    setIsUploading(true);
    try {
      if (orderId) await submitBalancePayment(Number(orderId), proofImage!);
      else await submitQuotationPayment(Number(quotationId), 'bank_transfer', proofImage);

      Alert.alert(
        'Payment Submitted! 🎉',
        orderId ? 'Your balance proof has been sent to Sales for verification. Pickup is available after confirmation.' : 'Your payment has been sent to our sales team for confirmation. Once confirmed, your order will be created.',
        [{ text: 'OK', onPress: () => router.push('/orders') }]
      );
    } catch (err: any) {
      Alert.alert('Submission Failed', err.message || 'Something went wrong. Please try again.');
    } finally {
      setIsUploading(false);
    }
  };

  return (
    <SafeAreaView style={[styles.container, { backgroundColor: colors.background }]}>
      <ScrollView contentContainerStyle={styles.scrollContent}>
        <View style={styles.header}>
          <TouchableOpacity style={[styles.backButton, { backgroundColor: '#2196F3' }]} onPress={() => router.back()}>
            <Text style={styles.backButtonText}>Back</Text>
          </TouchableOpacity>
          <Text style={[styles.title, { color: colors.text }]}>Payment</Text>
        </View>

        <View style={[styles.totalSection, { backgroundColor: colors.card, borderColor: colors.border }]}>
          <Text style={[styles.sectionTitle, { color: colors.text }]}>
            {orderId ? 'Statement of Account — Final Balance' : 'Statement of Account — Initial Payment'}
          </Text>
          <View style={styles.summaryRow}>
            <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>{orderId ? 'Order' : 'Quotation'}</Text>
            <Text style={[styles.summaryValue, { color: colors.text }]}>#{orderId || quotationId}</Text>
          </View>
          <View style={styles.summaryRow}>
            <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>
              {orderId ? 'Total Contract Amount' : 'Total Quotation Amount'}
            </Text>
            <Text style={[styles.summaryValue, { color: colors.text, fontWeight: '700' }]}>
              ₱{totalContract.toLocaleString('en-PH')}
            </Text>
          </View>
          {orderId ? (
            <View style={styles.summaryRow}>
              <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>Initial Payment Verified</Text>
              <Text style={[styles.summaryValue, { color: '#10B981', fontWeight: '600' }]}>
                ₱{initialPaidAmt.toLocaleString('en-PH')}
              </Text>
            </View>
          ) : (
            <View style={styles.summaryRow}>
              <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>Remaining Balance (Before Pickup)</Text>
              <Text style={[styles.summaryValue, { color: remainingBal > 0 ? '#F59E0B' : '#10B981', fontWeight: '600' }]}>
                {remainingBal > 0 ? `₱${remainingBal.toLocaleString('en-PH')}` : '₱0 (Paid in full)'}
              </Text>
            </View>
          )}
          {formattedDeadline && !orderId ? (
            <View style={styles.summaryRow}>
              <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>Payment Deadline (Valid Until)</Text>
              <Text style={[styles.summaryValue, { color: colors.text, fontWeight: '600' }]}>{formattedDeadline}</Text>
            </View>
          ) : null}
          <View style={styles.summaryRow}>
            <Text style={[styles.summaryLabel, { color: colors.textSecondary }]}>Payment Method</Text>
            <Text style={[styles.summaryValue, { color: colors.text }]}>Bank Transfer</Text>
          </View>
          <View style={[styles.summaryRow, styles.totalRow]}>
            <View style={{ flex: 1, paddingRight: 8 }}>
              <Text style={[styles.totalLabel, { color: colors.text }]}>
                {orderId ? 'Balance Due Now' : 'Amount Due Now'}
              </Text>
              <Text style={{ fontSize: 11, color: colors.textSecondary, marginTop: 2 }}>
                {orderId ? 'Required before pickup / release' : (dueLabel || 'Required before production')}
              </Text>
            </View>
            <Text style={[styles.totalValue, { color: '#2196F3' }]}>₱{amountDueNow.toLocaleString('en-PH')}</Text>
          </View>
        </View>

        {/* Bank or GCash Account Details Card */}
        <View style={[styles.totalSection, { backgroundColor: colors.card, borderColor: colors.border, marginTop: -4 }]}>
          <Text style={[styles.sectionTitle, { color: colors.text }]}>
            BMANNY bank transfer details
          </Text>
          {method === 'bank_transfer' ? (
            <View style={{ gap: 4, marginTop: 4 }}>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Bank: <Text style={{ fontWeight: '700', color: colors.text }}>{bpi.bank}</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Account no.: <Text style={{ fontWeight: '800', color: '#2196F3' }}>{bpi.account_number}</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Account Name: <Text style={{ fontWeight: '700', color: colors.text, fontStyle: 'italic' }}>{bpi.account_name}</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary, marginTop: 12 }}>
                Bank: <Text style={{ fontWeight: '700', color: colors.text }}>{goTyme.bank}</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Account no.: <Text style={{ fontWeight: '800', color: '#2196F3' }}>{goTyme.account_number}</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Account Name: <Text style={{ fontWeight: '700', color: colors.text, fontStyle: 'italic' }}>{goTyme.account_name}</Text>
              </Text>
            </View>
          ) : (
            <View style={{ gap: 4, marginTop: 4 }}>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                GCash Mobile #: <Text style={{ fontWeight: '800', color: '#dc2626' }}>0917 500 2815</Text>
              </Text>
              <Text style={{ fontSize: 13, color: colors.textSecondary }}>
                Account Name: <Text style={{ fontWeight: '700', color: colors.text, fontStyle: 'italic' }}>BManny Partners Inc.</Text>
              </Text>
            </View>
          )}
        </View>

        {method === 'cod' ? (
          <View style={[styles.codSection, { backgroundColor: colors.card, borderColor: colors.border }]}>
            <Text style={[styles.sectionTitle, { color: colors.text }]}>Cash on Delivery</Text>
            <Text style={[styles.codInstruction, { color: colors.textSecondary }]}>
              You will pay in cash when your order is delivered. Please have the exact amount ready.
            </Text>
          </View>
        ) : null}

        {method !== 'cod' && (
          <View style={[styles.uploadSection, { backgroundColor: colors.card, borderColor: colors.border }]}>
            <Text style={[styles.sectionTitle, { color: colors.text }]}>Upload Proof of Payment</Text>
            <Text style={[styles.uploadInstruction, { color: colors.textSecondary }]}>
              Take a screenshot or photo of your payment transaction
            </Text>

            {proofImage ? (
              <View style={styles.previewContainer}>
                <TouchableOpacity activeOpacity={0.9} onPress={() => setPreviewOpen(true)}>
                  <Image source={{ uri: proofImage }} style={styles.previewImage} resizeMode="contain" />
                  <View style={styles.previewHintBadge}>
                    <Text style={styles.previewHintText}>Tap to preview full photo</Text>
                  </View>
                </TouchableOpacity>
                <View style={styles.previewActions}>
                  <TouchableOpacity
                    style={[styles.previewActionBtn, { backgroundColor: '#2196F3' }]}
                    onPress={() => setPreviewOpen(true)}
                  >
                    <Text style={styles.previewActionText}>Preview</Text>
                  </TouchableOpacity>
                  <TouchableOpacity
                    style={[styles.previewActionBtn, { backgroundColor: colors.border }]}
                    onPress={handlePickImage}
                  >
                    <Text style={[styles.previewActionText, { color: colors.text }]}>Change</Text>
                  </TouchableOpacity>
                  <TouchableOpacity
                    style={[styles.previewActionBtn, { backgroundColor: '#ef4444' }]}
                    onPress={() => setProofImage(null)}
                  >
                    <Text style={styles.previewActionText}>Remove</Text>
                  </TouchableOpacity>
                </View>
              </View>
            ) : (
              <TouchableOpacity
                style={[styles.uploadButton, { backgroundColor: colors.border }]}
                onPress={handlePickImage}
              >
                <Text style={[styles.uploadButtonText, { color: colors.text }]}>Upload Image</Text>
              </TouchableOpacity>
            )}
          </View>
        )}

        <TouchableOpacity
          style={[styles.submitButton, { backgroundColor: '#2196F3' }, isUploading && { opacity: 0.6 }]}
          onPress={handleSubmit}
          disabled={isUploading}
        >
          <Text style={styles.submitButtonText}>
            {isUploading ? 'Submitting...' : method === 'cod' ? 'Confirm Cash on Delivery' : 'Submit Payment'}
          </Text>
        </TouchableOpacity>
      </ScrollView>

      <View style={[styles.navigationBar, { backgroundColor: colors.card, borderTopColor: colors.border }]}>
        <TouchableOpacity style={styles.navItem} onPress={() => router.push('/home')}>
          <HomeIcon colors={colors} />
          <Text style={[styles.navText, { color: colors.textSecondary }]}>Home</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.navItem} onPress={() => router.push('/orders')}>
          <OrdersIcon colors={colors} />
          <Text style={[styles.navText, { color: colors.textSecondary }]}>Orders</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.navItem} onPress={() => router.push('/messages')}>
          <MessagesIcon colors={colors} />
          <Text style={[styles.navText, { color: colors.textSecondary }]}>Messages</Text>
        </TouchableOpacity>
        <TouchableOpacity style={styles.navItem} onPress={() => router.push('/profile')}>
          <ProfileIcon colors={colors} />
          <Text style={[styles.navText, { color: colors.textSecondary }]}>Profile</Text>
        </TouchableOpacity>
      </View>
      <Modal visible={previewOpen && Boolean(proofImage)} transparent animationType="fade" onRequestClose={() => setPreviewOpen(false)}>
        <View style={styles.fullPreviewOverlay}>
          <TouchableOpacity style={styles.fullPreviewClose} onPress={() => setPreviewOpen(false)}>
            <Text style={styles.fullPreviewCloseText}>Close Preview</Text>
          </TouchableOpacity>
          {proofImage ? (
            <Image source={{ uri: proofImage }} style={styles.fullPreviewImg} resizeMode="contain" />
          ) : null}
        </View>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
  },
  scrollContent: {
    padding: 20,
    paddingBottom: 100,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 24,
  },
  backButton: {
    backgroundColor: '#2196F3',
    borderRadius: 12,
    paddingHorizontal: 16,
    paddingVertical: 10,
    marginRight: 16,
  },
  backButtonText: {
    color: '#ffffff',
    fontSize: 15,
    fontWeight: '700',
  },
  title: {
    fontSize: 24,
    fontWeight: '800',
    flex: 1,
  },
  totalSection: {
    borderRadius: 20,
    padding: 24,
    marginBottom: 20,
    borderWidth: 1,
  },
  summaryRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 8,
  },
  summaryLabel: {
    fontSize: 14,
  },
  summaryValue: {
    fontSize: 14,
    fontWeight: '600',
  },
  totalRow: {
    borderTopWidth: 1,
    borderTopColor: 'rgba(0, 0, 0, 0.1)',
    paddingTop: 12,
    marginTop: 8,
  },
  totalLabel: {
    fontSize: 16,
    fontWeight: '700',
  },
  totalValue: {
    fontSize: 18,
    fontWeight: '800',
  },
  sectionTitle: {
    fontSize: 18,
    fontWeight: '700',
    marginBottom: 16,
  },
  codSection: {
    borderRadius: 20,
    padding: 24,
    marginBottom: 20,
    borderWidth: 1,
    alignItems: 'center',
  },
  codInstruction: {
    fontSize: 14,
    textAlign: 'center',
    lineHeight: 20,
  },
  uploadSection: {
    borderRadius: 20,
    padding: 24,
    marginBottom: 20,
    borderWidth: 1,
  },
  uploadInstruction: {
    fontSize: 14,
    marginBottom: 20,
    lineHeight: 20,
  },
  uploadButtons: {
    flexDirection: 'row',
    gap: 12,
  },
  uploadButton: {
    flex: 1,
    borderRadius: 12,
    padding: 16,
    alignItems: 'center',
  },
  uploadButtonText: {
    fontSize: 14,
    fontWeight: '600',
  },
  previewContainer: {
    position: 'relative',
    gap: 10,
  },
  previewImage: {
    width: '100%',
    height: 240,
    borderRadius: 12,
    backgroundColor: 'rgba(15, 23, 42, 0.25)',
  },
  previewHintBadge: {
    position: 'absolute',
    bottom: 10,
    alignSelf: 'center',
    backgroundColor: 'rgba(0, 0, 0, 0.68)',
    borderRadius: 16,
    paddingHorizontal: 12,
    paddingVertical: 5,
  },
  previewHintText: {
    color: '#ffffff',
    fontSize: 11.5,
    fontWeight: '700',
  },
  previewActions: {
    flexDirection: 'row',
    gap: 8,
  },
  previewActionBtn: {
    flex: 1,
    borderRadius: 10,
    paddingVertical: 10,
    alignItems: 'center',
  },
  previewActionText: {
    color: '#ffffff',
    fontSize: 12.5,
    fontWeight: '700',
  },
  fullPreviewOverlay: {
    flex: 1,
    backgroundColor: 'rgba(0, 0, 0, 0.94)',
    justifyContent: 'center',
    alignItems: 'center',
    padding: 16,
  },
  fullPreviewImg: {
    width: '100%',
    height: '80%',
  },
  fullPreviewClose: {
    position: 'absolute',
    top: 48,
    right: 20,
    zIndex: 10,
    backgroundColor: '#2196F3',
    borderRadius: 12,
    paddingHorizontal: 16,
    paddingVertical: 9,
  },
  fullPreviewCloseText: {
    color: '#ffffff',
    fontSize: 13,
    fontWeight: '800',
  },
  removeButton: {
    position: 'absolute',
    top: 10,
    right: 10,
    backgroundColor: 'rgba(0, 0, 0, 0.7)',
    borderRadius: 20,
    paddingHorizontal: 16,
    paddingVertical: 8,
  },
  removeButtonText: {
    color: '#ffffff',
    fontSize: 12,
    fontWeight: '600',
  },
  submitButton: {
    borderRadius: 14,
    padding: 18,
    alignItems: 'center',
  },
  submitButtonText: {
    color: '#ffffff',
    fontSize: 16,
    fontWeight: '700',
  },

  /* NAVIGATION BAR */
  navigationBar: {
    flexDirection: 'row',
    borderTopWidth: 1,
    paddingBottom: 20,
  },
  navItem: {
    flex: 1,
    paddingVertical: 15,
    alignItems: 'center',
  },
  navText: {
    fontSize: 12,
    fontWeight: '600',
    marginTop: 4,
  },
  navIcon: {
    width: 24,
    height: 24,
    resizeMode: 'contain',
  },
});
